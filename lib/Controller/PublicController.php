<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Controller;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Service\NotFoundException;
use OCA\NextWiki\Service\PublicService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * The public, read-only site of a wiki. Everything here is served from
 * published revisions of public pages; see PublicService.
 */
class PublicController extends Controller {
	public function __construct(
		IRequest $request,
		private WikiService $wikis,
		private PublicService $public,
		private IInitialState $initialState,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/s/{slug}', postfix: 'home')]
	public function home(string $slug): TemplateResponse {
		return $this->site($slug, '');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/s/{slug}/{path}', requirements: ['path' => '.+'], postfix: 'page')]
	public function page(string $slug, string $path): TemplateResponse {
		return $this->site($slug, $path);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/{slug}/pages')]
	public function pages(string $slug): JSONResponse {
		return $this->handle(function () use ($slug) {
			$wiki = $this->wikis->getBySlug($slug);
			$pages = $this->public->publicPages($wiki);
			return [
				'wiki' => ['title' => $wiki->getTitle(), 'homePage' => $this->homePage($wiki->getHomePage(), $pages)],
				'pages' => array_map(fn (Page $page) => $this->pageSummary($page), $pages),
				'files' => PublicService::visibleFiles($pages),
			];
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/{slug}/page')]
	public function pageContent(string $slug, string $path): JSONResponse {
		return $this->handle(function () use ($slug, $path) {
			$wiki = $this->wikis->getBySlug($slug);
			$page = $this->public->page($wiki, $path);
			return ['page' => $this->pageSummary($page), 'content' => $this->public->content($page)];
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/{slug}/file')]
	public function file(string $slug, string $path): Response {
		try {
			$wiki = $this->wikis->getBySlug($slug);
			$file = $this->public->attachment($wiki, $path);
			$mime = $file['mime'];
			$inline = preg_match('#^(image/(png|jpe?g|gif|webp|avif|bmp)|application/pdf|audio/|video/|text/plain)#', $mime) === 1;
			$response = new DataDisplayResponse($file['content'], Http::STATUS_OK, [
				'Content-Type' => $inline ? $mime : 'application/octet-stream',
				'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode(basename($path)) . '"',
				'X-Content-Type-Options' => 'nosniff',
			]);
			$response->setETag($file['hash']);
			$response->cacheFor(3600, true);
			return $response;
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	private function site(string $slug, string $path): TemplateResponse {
		try {
			$wiki = $this->wikis->getBySlug($slug);
		} catch (NotFoundException) {
			$response = new TemplateResponse('core', '404', [], 'guest');
			$response->setStatus(Http::STATUS_NOT_FOUND);
			return $response;
		}
		$this->initialState->provideInitialState('public', [
			'slug' => $slug,
			'title' => $wiki->getTitle(),
			'path' => $path,
		]);
		Util::addScript(Application::APP_ID, 'nextwiki-public');
		Util::addStyle(Application::APP_ID, 'nextwiki-public');
		$response = new PublicTemplateResponse(Application::APP_ID, 'public');
		$response->setHeaderTitle($wiki->getTitle());
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain('*');
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	/**
	 * @param list<Page> $pages
	 */
	private function homePage(?string $configured, array $pages): ?string {
		foreach ($pages as $page) {
			if (PublicService::path($page) === $configured) {
				return $configured;
			}
		}
		return null;
	}

	private function pageSummary(Page $page): array {
		return [
			'path' => PublicService::path($page),
			'title' => $page->getPublishedTitle() ?? $page->getTitle(),
			'frontmatter' => $page->getPublishedFrontmatter(),
			'publishedAt' => $page->getPublishedAt(),
		];
	}

	private function handle(callable $fn): JSONResponse {
		try {
			return new JSONResponse($fn());
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	private function error(\Throwable $e): JSONResponse {
		if ($e instanceof NotFoundException || $e instanceof \OCP\Files\NotFoundException || $e instanceof \InvalidArgumentException) {
			// Same answer for missing and private pages, so visitors can't probe.
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$this->logger->error('NextWiki public site error: ' . $e->getMessage(), ['exception' => $e]);
		return new JSONResponse(['error' => 'Something went wrong'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}
}
