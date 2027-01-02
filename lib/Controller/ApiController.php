<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Controller;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\BlobStore;
use OCA\NextWiki\Service\ConflictCopyService;
use OCA\NextWiki\BackgroundJob\ThinHistory;
use OCA\NextWiki\Service\ConflictException;
use OCA\NextWiki\Service\HistoryRetention;
use OCA\NextWiki\Service\DataFileService;
use OCA\NextWiki\Service\ShareLinkService;
use OCA\NextWiki\Service\ExportService;
use OCA\NextWiki\Service\ForbiddenException;
use OCA\NextWiki\Service\IndexJobService;
use OCA\NextWiki\Service\IndexService;
use OCA\NextWiki\Service\NotFoundException;
use OCA\NextWiki\Service\PageService;
use OCA\NextWiki\Service\PublishJobService;
use OCA\NextWiki\Service\PublishService;
use OCA\NextWiki\Service\RevisionService;
use OCA\NextWiki\Service\WikiService;
use OCA\NextWiki\Util\PathUtil;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * JSON API for the wiki web UI. Every endpoint is scoped to wikis the current
 * user owns.
 */
class ApiController extends Controller {
	public function __construct(
		IRequest $request,
		private ?string $userId,
		private WikiService $wikis,
		private IndexService $index,
		private PageService $pages,
		private RevisionService $revisions,
		private PublishService $publisher,
		private PublishJobService $publishJobs,
		private IndexJobService $indexJobs,
		private IJobList $jobList,
		private DataFileService $dataFiles,
		private ConflictCopyService $conflictCopies,
		private ShareLinkService $shareLinks,
		private BlobStore $blobs,
		private ExportService $exporter,
		private IAppManager $apps,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis')]
	public function listWikis(): JSONResponse {
		return $this->handle(fn () => ['wikis' => $this->wikis->listForUser($this->uid())]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis')]
	public function createWiki(string $path, ?string $title = null): JSONResponse {
		return $this->handle(function () use ($path, $title) {
			$wiki = $this->wikis->create($this->uid(), $path, $title);
			// Answer at once; the pages are indexed in chunks in the background.
			return ['wiki' => $wiki, 'indexing' => $this->indexJobs->start($wiki)];
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}')]
	public function getWiki(int $wikiId): JSONResponse {
		return $this->handle(function () use ($wikiId) {
			$wiki = $this->wiki($wikiId);
			$root = $this->wikis->rootFolder($wiki, $this->uid());
			return [
				'wiki' => $wiki,
				'rootPath' => $this->userPath($root),
				'obsidian' => $this->obsidianSettings($root),
				'indexing' => $this->indexJobs->status($wiki),
			];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/wikis/{wikiId}')]
	public function updateWiki(int $wikiId, ?string $title = null, ?string $homePage = null, ?bool $publicEnabled = null, ?string $publicSlug = null, ?string $publishDefault = null, ?string $folderNotes = null, ?string $exportFolder = null, ?array $propertyFiles = null, ?bool $autoPublish = null, ?string $historyRetention = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $title, $homePage, $publicEnabled, $publicSlug, $publishDefault, $folderNotes, $exportFolder, $propertyFiles, $autoPublish, $historyRetention) {
			$params = $this->request->getParams();
			$settings = [];
			if ($title !== null) {
				$settings['title'] = $title;
			}
			if (array_key_exists('homePage', $params)) {
				$settings['homePage'] = $homePage;
			}
			if (array_key_exists('publicSlug', $params)) {
				$settings['publicSlug'] = $publicSlug;
			}
			if ($publicEnabled !== null) {
				$settings['publicEnabled'] = $publicEnabled;
			}
			if ($publishDefault !== null) {
				$settings['publishDefault'] = $publishDefault;
			}
			if ($folderNotes !== null) {
				$settings['folderNotes'] = $folderNotes;
			}
			if (array_key_exists('exportFolder', $params)) {
				$settings['exportFolder'] = $exportFolder;
			}
			if ($propertyFiles !== null) {
				$settings['propertyFiles'] = array_values(array_map('strval', $propertyFiles));
			}
			if ($autoPublish !== null) {
				$settings['autoPublish'] = $autoPublish;
			}
			if ($historyRetention !== null) {
				$settings['historyRetention'] = $historyRetention;
			}
			$wiki = $this->wikis->update($this->editable($wikiId), $settings);
			if (HistoryRetention::mode($wiki) === HistoryRetention::THIN) {
				// Added here, not in info.xml, so it runs only where someone uses it.
				$this->jobList->add(ThinHistory::class);
			}
			return ['wiki' => $wiki];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/wikis/{wikiId}')]
	public function deleteWiki(int $wikiId): JSONResponse {
		return $this->handle(function () use ($wikiId) {
			$this->wikis->delete($this->editable($wikiId));
			$this->indexJobs->forget($wikiId);
			$this->shareLinks->forget($wikiId);
			return ['deleted' => true];
		});
	}

	/**
	 * The wiki's private share links. Editors only, since a link shows
	 * published pages to anyone who has it.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/share-links')]
	public function shareLinks(int $wikiId): JSONResponse {
		return $this->handle(fn () => ['links' => $this->shareLinks->list($this->editable($wikiId))]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/share-links')]
	public function createShareLink(int $wikiId, string $folder = '', string $label = '', ?string $password = null, ?int $expiresAt = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $folder, $label, $password, $expiresAt) {
			$wiki = $this->editable($wikiId);
			$token = $this->shareLinks->create($wiki, $folder, $label, $password, $expiresAt, $this->uid());
			return ['token' => $token, 'links' => $this->shareLinks->list($wiki)];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/wikis/{wikiId}/share-links/{token}')]
	public function deleteShareLink(int $wikiId, string $token): JSONResponse {
		return $this->handle(function () use ($wikiId, $token) {
			$wiki = $this->editable($wikiId);
			$this->shareLinks->delete($wiki, $token);
			return ['links' => $this->shareLinks->list($wiki)];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/reindex')]
	public function reindex(int $wikiId): JSONResponse {
		return $this->handle(fn () => ['indexing' => $this->indexJobs->start($this->editable($wikiId))]);
	}

	/**
	 * Indexes the wiki's next chunk of pages, if it is being indexed, and
	 * returns the progress. An open wiki calls this to move indexing along
	 * and show how far it is; the background job does the same without it.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/index-job')]
	public function stepIndexJob(int $wikiId): JSONResponse {
		return $this->handle(function () use ($wikiId) {
			$wiki = $this->wiki($wikiId);
			// Readers see progress; only editors move it along.
			$state = $this->wikis->access($wiki, $this->uid()) === WikiService::ACCESS_EDIT
				? $this->indexJobs->step($wiki)
				: $this->indexJobs->status($wiki);
			return ['indexing' => $state];
		});
	}

	/**
	 * All pages with their index data, plus every file path for link resolution.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/pages')]
	public function listPages(int $wikiId): JSONResponse {
		return $this->handle(function () use ($wikiId) {
			$wiki = $this->wiki($wikiId);
			return [
				'pages' => $this->pageMapperList($wiki),
				'files' => $this->index->files($wiki),
			];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/pages')]
	public function createPage(int $wikiId, string $path, string $content = ''): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $content) {
			$wiki = $this->editable($wikiId);
			return ['page' => $this->pages->create($wiki, $path, $content, $this->uid())];
		}, Http::STATUS_CREATED);
	}

	/**
	 * Everything the page view needs: index data, the working copy, the
	 * published revision and the user's autosaved draft.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/page')]
	public function getPage(int $wikiId, string $path): JSONResponse {
		return $this->handle(function () use ($wikiId, $path) {
			$wiki = $this->wiki($wikiId);
			$page = $this->pages->findIncludingDeleted($wiki, $path);
			$working = null;
			$conflicts = [];
			if ($page->getDeletedAt() === null) {
				$working = $this->pages->working($wiki, $page, $this->uid());
				if (($wiki->getAccess() ?? $this->wikis->access($wiki, $this->uid())) === WikiService::ACCESS_EDIT) {
					$conflicts = $this->conflictCopies->copies($wiki, $page, $this->uid());
				}
			}
			$published = null;
			if ($page->getPublishedRevId() !== null) {
				$revision = $this->revisions->get($page, $page->getPublishedRevId());
				$published = [
					'revision' => $revision,
					'content' => $this->revisions->content($revision),
					'public' => PublishService::isPublic($wiki, $page),
				];
			}
			return [
				'page' => $page,
				'deleted' => $page->getDeletedAt() !== null,
				'working' => $working,
				'head' => $this->revisions->head($page),
				'published' => $published,
				'draft' => $this->pages->getDraft($page, $this->uid()),
				'trashbin' => $this->trashbin(),
				'conflicts' => $conflicts,
			];
		});
	}

	/**
	 * Raw content of another page, for embeds and transclusion in the reader.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/content')]
	public function content(int $wikiId, string $path, string $version = 'working'): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $version) {
			$wiki = $this->wiki($wikiId);
			$page = $this->pages->findIncludingDeleted($wiki, $path);
			if ($version === 'published') {
				if ($page->getPublishedRevId() === null) {
					throw new NotFoundException('The page is not published');
				}
				return ['content' => $this->revisions->content($this->revisions->get($page, $page->getPublishedRevId()))];
			}
			if ($page->getDeletedAt() !== null) {
				throw new NotFoundException('The page was deleted');
			}
			return ['content' => $this->pages->working($wiki, $page, $this->uid())['content']];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/wikis/{wikiId}/page')]
	public function savePage(int $wikiId, string $path, string $content, ?string $etag = null, ?string $message = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $content, $etag, $message) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->find($wiki, $path);
			$page = $this->pages->save($wiki, $page, $content, $etag, $this->uid(), $message);
			return [
				'page' => $page,
				'working' => $this->pages->working($wiki, $page, $this->uid()),
				'head' => $this->revisions->head($page),
			];
		});
	}

	/**
	 * Moves the page's file to the trash, or deletes it when the trash app
	 * is off. Readers keep the published version until the deletion is
	 * published.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/wikis/{wikiId}/page')]
	public function trashPage(int $wikiId, string $path): JSONResponse {
		return $this->handle(function () use ($wikiId, $path) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->trash($wiki, $this->pages->find($wiki, $path), $this->uid());
			return [
				'page' => $page,
				'inTrash' => $this->trashbin(),
				'published' => $page->getPublishedRevId() !== null,
			];
		});
	}

	/**
	 * A conflicted copy of a page with the page's text from before the
	 * conflict, for the merge view.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/page/conflict')]
	public function getConflictCopy(int $wikiId, string $path, string $copy): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $copy) {
			$wiki = $this->editable($wikiId);
			return $this->conflictCopies->compare($wiki, $this->pages->find($wiki, $path), $copy, $this->uid());
		});
	}

	/**
	 * Settles a conflicted copy: saves `content` as the page when given (the
	 * copy's text or a merge), then moves the copy to the trash.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/page/conflict')]
	public function resolveConflictCopy(int $wikiId, string $path, string $copy, ?string $content = null, ?string $etag = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $copy, $content, $etag) {
			$wiki = $this->editable($wikiId);
			$page = $this->conflictCopies->resolve($wiki, $this->pages->find($wiki, $path), $copy, $content, $etag, $this->uid());
			return [
				'page' => $page,
				'working' => $this->pages->working($wiki, $page, $this->uid()),
				'head' => $this->revisions->head($page),
				'conflicts' => $this->conflictCopies->copies($wiki, $page, $this->uid()),
			];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/page/publish')]
	public function publish(int $wikiId, string $path, ?int $revisionId = null, ?string $message = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $revisionId, $message) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->findIncludingDeleted($wiki, $path);
			$revision = $revisionId !== null ? $this->revisions->get($page, $revisionId) : null;
			$page = $this->publisher->publish($wiki, $page, $revision, $message, $this->uid());
			return ['page' => $page, 'public' => PublishService::isPublic($wiki, $page)];
		});
	}

	/**
	 * The Changes to publish list: pages that are new, edited, moved or
	 * deleted compared with their published version.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/pending')]
	public function pending(int $wikiId): JSONResponse {
		return $this->handle(function () use ($wikiId) {
			$wiki = $this->wiki($wikiId);
			return [
				'pending' => array_map(fn ($item) => [
					'page' => $item['page'],
					'change' => $item['change'],
				], $this->publisher->pending($wiki)),
				// Large publishes still running, so their pages show as publishing.
				'jobs' => $this->publishJobs->active($wiki),
			];
		});
	}

	/**
	 * Publishes several pending changes at once.
	 *
	 * @param list<int> $pageIds
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/publish')]
	public function publishMany(int $wikiId, array $pageIds = [], ?string $message = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $pageIds, $message) {
			$wiki = $this->editable($wikiId);
			$ids = array_values(array_filter(array_map('intval', $pageIds), fn ($id) => $id > 0));
			// Small batches answer with the published ids; large ones with a
			// publish job that carries on in the background.
			return $this->publishJobs->start($wiki, $ids, $message, $this->uid());
		});
	}

	/**
	 * Publishes the next chunk of a publish job and returns its progress. An
	 * open Changes to publish page calls this to move the job along and show
	 * how far it is; the background job does the same without it.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/publish-jobs/{jobId}')]
	public function stepPublishJob(int $wikiId, int $jobId): JSONResponse {
		return $this->handle(function () use ($wikiId, $jobId) {
			$wiki = $this->editable($wikiId);
			return ['job' => $this->publishJobs->step($this->publishJobs->get($wiki, $jobId))];
		});
	}

	/**
	 * Adds a row to a CSV or JSON data file, for a plugin. The row is a JSON
	 * object string, so empty objects stay objects.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/data-rows')]
	public function addDataRow(int $wikiId, string $path, string $row, string $pointer = '', ?string $message = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $row, $pointer, $message) {
			$wiki = $this->editable($wikiId);
			$this->dataFiles->addRow($wiki, $path, $pointer, self::jsonObject($row, 'The row'), $this->uid(), $message);
			return ['added' => 1];
		});
	}

	/**
	 * Changes the rows of a CSV or JSON data file whose `key` field equals
	 * `value`, for a plugin. A null in the patch clears the field.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/wikis/{wikiId}/data-rows')]
	public function updateDataRows(int $wikiId, string $path, string $key, string $value, string $patch, string $pointer = '', ?string $message = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $key, $value, $patch, $pointer, $message) {
			$wiki = $this->editable($wikiId);
			$count = $this->dataFiles->updateRows($wiki, $path, $pointer, $key, $value, self::jsonObject($patch, 'The patch'), $this->uid(), $message);
			return ['updated' => $count];
		});
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function jsonObject(string $json, string $what): array {
		$decoded = json_decode($json, false, 64);
		if (!$decoded instanceof \stdClass) {
			throw new \InvalidArgumentException($what . ' must be a JSON object');
		}
		/** @var array<string, mixed> */
		return json_decode($json, true, 64);
	}

	/**
	 * Changes frontmatter properties for a plugin. The patch is a JSON object
	 * string, so empty objects stay objects; a null value removes the key.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/wikis/{wikiId}/page/properties')]
	public function setProperties(int $wikiId, string $path, string $patch, ?string $message = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $patch, $message) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->find($wiki, $path);
			$decoded = json_decode($patch, false, 64);
			if (!$decoded instanceof \stdClass) {
				throw new \InvalidArgumentException('The properties must be a JSON object');
			}
			$page = $this->pages->setProperties($wiki, $page, get_object_vars($decoded), $this->uid(), $message);
			return [
				'page' => $page,
				'working' => $this->pages->working($wiki, $page, $this->uid()),
				'head' => $this->revisions->head($page),
			];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/page/unpublish')]
	public function unpublish(int $wikiId, string $path): JSONResponse {
		return $this->handle(function () use ($wikiId, $path) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->findIncludingDeleted($wiki, $path);
			return ['page' => $this->publisher->unpublish($page)];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/page/revisions')]
	public function revisions(int $wikiId, string $path, int $limit = 100, int $offset = 0): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $limit, $offset) {
			$wiki = $this->wiki($wikiId);
			$page = $this->pages->findIncludingDeleted($wiki, $path);
			return ['revisions' => $this->revisions->history($page, max(1, min($limit, 500)), max(0, $offset))];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/page/revision')]
	public function revision(int $wikiId, string $path, int $id): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $id) {
			$wiki = $this->wiki($wikiId);
			$page = $this->pages->findIncludingDeleted($wiki, $path);
			$revision = $this->revisions->get($page, $id);
			return ['revision' => $revision, 'content' => $this->revisions->content($revision)];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/page/restore')]
	public function restore(int $wikiId, string $path, int $revisionId): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $revisionId) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->find($wiki, $path);
			$revision = $this->revisions->get($page, $revisionId);
			$page = $this->pages->restore($wiki, $page, $revision, $this->uid());
			return ['page' => $page, 'head' => $this->revisions->head($page)];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/wikis/{wikiId}/page/draft')]
	public function putDraft(int $wikiId, string $path, string $content, ?int $baseRevId = null, ?string $baseEtag = null): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $content, $baseRevId, $baseEtag) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->find($wiki, $path);
			return ['draft' => $this->pages->putDraft($page, $this->uid(), $content, $baseRevId, $baseEtag)];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/wikis/{wikiId}/page/draft')]
	public function deleteDraft(int $wikiId, string $path): JSONResponse {
		return $this->handle(function () use ($wikiId, $path) {
			$wiki = $this->editable($wikiId);
			$page = $this->pages->find($wiki, $path);
			$this->pages->deleteDraft($page, $this->uid());
			return ['deleted' => true];
		});
	}

	/**
	 * Streams a file from the wiki folder (images, PDFs and other attachments).
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/file')]
	public function file(int $wikiId, string $path): Response {
		try {
			$wiki = $this->wiki($wikiId);
			$path = PathUtil::normalize($path);
			if (PathUtil::isIgnored($path)) {
				throw new NotFoundException('File not found');
			}
			$node = $this->wikis->rootFolder($wiki, $this->uid())->get($path);
			if (!$node instanceof File) {
				throw new NotFoundException('File not found');
			}
			return $this->stream($node->fopen('rb'), $node->getMimetype(), $node->getName(), $node->getSize(), $node->getEtag());
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	/**
	 * What the browser needs to render the static export.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/export')]
	public function exportPlan(int $wikiId): JSONResponse {
		return $this->handle(fn () => $this->exporter->plan($this->editable($wikiId)));
	}

	/**
	 * Writes the static export from pages the browser rendered.
	 *
	 * @param array<string, array{html: string}> $pages
	 * @param list<array<string, mixed>> $nav
	 * @param array<string, string> $data
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/export')]
	public function export(int $wikiId, array $pages = [], array $nav = [], array $data = [], string $search = '[]'): JSONResponse {
		return $this->handle(function () use ($wikiId, $pages, $nav, $data, $search) {
			$wiki = $this->editable($wikiId);
			$rendered = [];
			foreach ($pages as $path => $page) {
				if (is_array($page) && is_string($page['html'] ?? null)) {
					$rendered[(string)$path] = ['html' => $page['html']];
				}
			}
			$json = [];
			foreach ($data as $name => $text) {
				if (is_string($text)) {
					$json[(string)$name] = $text;
				}
			}
			return ['result' => $this->exporter->write($wiki, $this->uid(), $rendered, array_values(array_filter($nav, 'is_array')), $json, $search)];
		});
	}

	/**
	 * An attachment exactly as it was when the page was published, from the
	 * page's attachment manifest. Readers of the published page see these
	 * bytes even if the file in the vault changed since.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/published-file')]
	public function publishedFile(int $wikiId, string $page, string $path): Response {
		try {
			$wiki = $this->wiki($wikiId);
			$entry = $this->pages->findIncludingDeleted($wiki, $page);
			$manifest = json_decode($entry->getPublishedManifest() ?? '{}', true);
			$path = PathUtil::normalize($path);
			$item = is_array($manifest) ? ($manifest[$path] ?? null) : null;
			if (!is_array($item) || !is_string($item['hash'] ?? null)) {
				// Not pinned by this page (an image inside a transcluded note,
				// for example): signed-in readers can see the vault file anyway.
				if (PathUtil::isIgnored($path)) {
					throw new NotFoundException('File not found');
				}
				$node = $this->wikis->rootFolder($wiki, $this->uid())->get($path);
				if (!$node instanceof File) {
					throw new NotFoundException('File not found');
				}
				return $this->stream($node->fopen('rb'), $node->getMimetype(), $node->getName(), $node->getSize(), $node->getEtag());
			}
			$bytes = $this->blobs->get($item['hash']);
			$handle = fopen('php://temp', 'r+b');
			if ($handle === false) {
				throw new \RuntimeException('Could not buffer the file');
			}
			fwrite($handle, $bytes);
			rewind($handle);
			return $this->stream($handle, (string)($item['mime'] ?? 'application/octet-stream'), basename($path), strlen($bytes), $item['hash']);
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	/**
	 * A script from the wiki folder (such as a plugin's custom directives),
	 * returned only when an editor approved this exact version. A changed
	 * file stays off until someone approves it again.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/wikis/{wikiId}/script')]
	public function script(int $wikiId, string $path): JSONResponse {
		return $this->handle(function () use ($wikiId, $path) {
			$wiki = $this->wiki($wikiId);
			$path = PathUtil::normalize($path);
			$node = $this->wikis->rootFolder($wiki, $this->uid())->get($path);
			if (!$node instanceof File) {
				throw new NotFoundException('Script not found');
			}
			$content = $node->getContent();
			$hash = hash('sha256', $content);
			$approved = $wiki->getSettingsArray()['approvedScripts'][$path] ?? null;
			return [
				'path' => $path,
				'hash' => $hash,
				'approved' => $approved === $hash,
				'content' => $approved === $hash ? $content : null,
			];
		});
	}

	/**
	 * Approves the current version of a script in the wiki folder.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/script/approve')]
	public function approveScript(int $wikiId, string $path, string $hash): JSONResponse {
		return $this->handle(function () use ($wikiId, $path, $hash) {
			$wiki = $this->editable($wikiId);
			$path = PathUtil::normalize($path);
			$node = $this->wikis->rootFolder($wiki, $this->uid())->get($path);
			if (!$node instanceof File) {
				throw new NotFoundException('Script not found');
			}
			if (hash('sha256', $node->getContent()) !== $hash) {
				throw new \InvalidArgumentException('The script changed since you looked at it; review it again');
			}
			return ['wiki' => $this->wikis->approveScript($wiki, $path, $hash)];
		});
	}

	/**
	 * Saves an uploaded file (for example a pasted image) into the wiki's
	 * attachment folder, following the Obsidian setting when there is one.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/wikis/{wikiId}/attachments')]
	public function upload(int $wikiId, string $pagePath = ''): JSONResponse {
		return $this->handle(function () use ($wikiId, $pagePath) {
			$wiki = $this->editable($wikiId);
			$upload = $this->request->getUploadedFile('file');
			if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
				throw new \InvalidArgumentException('No file was uploaded');
			}
			$root = $this->wikis->rootFolder($wiki, $this->uid());
			$folderPath = $this->attachmentFolder($root, PathUtil::normalize($pagePath));
			$folder = $root;
			if ($folderPath !== '') {
				$folder = $root->nodeExists($folderPath) ? $root->get($folderPath) : $root->newFolder($folderPath);
			}
			if (!$folder instanceof Folder) {
				throw new \InvalidArgumentException('The attachment folder is a file');
			}
			$name = $this->safeName((string)$upload['name']);
			$name = $folder->getNonExistingName($name);
			$handle = fopen($upload['tmp_name'], 'rb');
			if ($handle === false) {
				throw new \RuntimeException('Could not read the upload');
			}
			$file = $folder->newFile($name, $handle);
			$this->index->invalidateFiles($wiki);
			$relative = PathUtil::relative($root->getPath(), $file->getPath()) ?? $name;
			return ['path' => $relative, 'name' => $name];
		}, Http::STATUS_CREATED);
	}

	private function pageMapperList(Wiki $wiki): array {
		return array_map(function (Page $page) use ($wiki) {
			$data = $page->jsonSerialize();
			$data['public'] = PublishService::isPublic($wiki, $page);
			return $data;
		}, $this->index->pages($wiki));
	}

	/**
	 * @return array{attachmentFolderPath: string, useMarkdownLinks: bool, newLinkFormat: string}
	 */
	private function obsidianSettings(Folder $root): array {
		$settings = ['attachmentFolderPath' => 'attachments', 'useMarkdownLinks' => false, 'newLinkFormat' => 'shortest'];
		try {
			$file = $root->get('.obsidian/app.json');
			if ($file instanceof File) {
				$json = json_decode($file->getContent(), true);
				if (is_array($json)) {
					if (isset($json['attachmentFolderPath']) && is_string($json['attachmentFolderPath'])) {
						$settings['attachmentFolderPath'] = $json['attachmentFolderPath'];
					}
					if (isset($json['useMarkdownLinks'])) {
						$settings['useMarkdownLinks'] = (bool)$json['useMarkdownLinks'];
					}
					if (isset($json['newLinkFormat']) && is_string($json['newLinkFormat'])) {
						$settings['newLinkFormat'] = $json['newLinkFormat'];
					}
				}
			}
		} catch (\Throwable) {
			// No Obsidian settings: keep the defaults.
		}
		return $settings;
	}

	/**
	 * Obsidian's attachmentFolderPath: `/` is the vault root, `./` the note's
	 * folder, `./sub` a folder under the note's folder, anything else a path
	 * from the vault root.
	 */
	private function attachmentFolder(Folder $root, string $pagePath): string {
		$setting = $this->obsidianSettings($root)['attachmentFolderPath'];
		$noteDir = PathUtil::dirname($pagePath);
		if ($setting === '/' || $setting === '') {
			return '';
		}
		if ($setting === './' || $setting === '.') {
			return $noteDir;
		}
		if (str_starts_with($setting, './')) {
			return PathUtil::normalize($noteDir . '/' . substr($setting, 2));
		}
		return PathUtil::normalize($setting);
	}

	private function safeName(string $name): string {
		$name = basename(str_replace('\\', '/', $name));
		$name = preg_replace('/[\x00-\x1f\/:*?"<>|]/', '_', $name) ?? 'file';
		$name = ltrim($name, '.');
		return $name === '' ? 'Pasted file' : mb_substr($name, 0, 200);
	}

	private function userPath(Folder $root): string {
		// /<user>/files/Some/Folder -> Some/Folder
		$parts = explode('/', ltrim($root->getPath(), '/'), 3);
		return $parts[2] ?? '';
	}

	/**
	 * @param resource $handle
	 */
	private function stream($handle, string $mime, string $name, int|float $size, string $etag): Response {
		$response = new StreamResponse($handle);
		$inline = preg_match('#^(image/(png|jpe?g|gif|webp|avif|bmp)|application/pdf|audio/|video/|text/plain)#', $mime) === 1;
		$response->addHeader('Content-Type', $inline ? $mime : 'application/octet-stream');
		$response->addHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($name) . '"');
		$response->addHeader('Content-Length', (string)$size);
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->setETag($etag);
		return $response;
	}

	private function uid(): string {
		if ($this->userId === null) {
			throw new NotFoundException('Not logged in');
		}
		return $this->userId;
	}

	private function wiki(int $id): Wiki {
		return $this->wikis->getForUser($id, $this->uid());
	}

	/**
	 * The wiki, for an action that changes it.
	 *
	 * @throws ForbiddenException when the user may only read it
	 */
	/** Whether deleted files go to the Nextcloud trash for this user. */
	private function trashbin(): bool {
		return $this->apps->isEnabledForUser('files_trashbin');
	}

	private function editable(int $id): Wiki {
		$wiki = $this->wiki($id);
		$this->wikis->requireEditor($wiki, $this->uid());
		return $wiki;
	}

	private function handle(callable $fn, int $status = Http::STATUS_OK): JSONResponse {
		try {
			return new JSONResponse($fn(), $status);
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	private function error(\Throwable $e): JSONResponse {
		if ($e instanceof ConflictException) {
			return new JSONResponse([
				'error' => $e->getMessage(),
				'conflict' => [
					'content' => $e->currentContent,
					'etag' => $e->currentEtag,
					'revisionId' => $e->currentRevisionId,
				],
			], Http::STATUS_CONFLICT);
		}
		if ($e instanceof NotFoundException || $e instanceof \OCP\Files\NotFoundException) {
			return new JSONResponse(['error' => $e->getMessage() ?: 'Not found'], Http::STATUS_NOT_FOUND);
		}
		if ($e instanceof ForbiddenException) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
		if ($e instanceof \InvalidArgumentException) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		if ($e instanceof \OCP\Files\NotPermittedException) {
			return new JSONResponse(['error' => 'You do not have permission to change this file'], Http::STATUS_FORBIDDEN);
		}
		$this->logger->error('NextWiki API error: ' . $e->getMessage(), ['exception' => $e]);
		return new JSONResponse(['error' => 'Something went wrong on the server'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}
}
