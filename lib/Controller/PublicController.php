<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Controller;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Service\LinkLockedException;
use OCA\NextWiki\Service\NotFoundException;
use OCA\NextWiki\Service\PublicService;
use OCA\NextWiki\Service\ShareLinkService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\ISession;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * The public, read-only site of a wiki (`/s/{slug}`) and private share links
 * (`/l/{token}`). Everything here is served from published revisions: public
 * pages on the site, and every published page in the link's folder on a
 * link; see PublicService and ShareLinkService.
 */
class PublicController extends Controller {
	public function __construct(
		IRequest $request,
		private WikiService $wikis,
		private PublicService $public,
		private ShareLinkService $links,
		private ISession $session,
		private IURLGenerator $urlGenerator,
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
	public function page(string $slug, string $path): Response {
		try {
			$wiki = $this->wikis->getBySlug($slug);
			$target = PublicService::resolve($this->public->publicPages($wiki), $path);
			if ($target['redirect']) {
				// An alias, an old path or a different spelling: send visitors,
				// and search engines, on to the page's own address.
				return $this->redirectTo('s/' . rawurlencode($slug), $target['address']);
			}
		} catch (\Throwable) {
			// The site shows its own "not published" message.
		}
		return $this->site($slug, $path);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/{slug}/pages')]
	public function pages(string $slug): JSONResponse {
		return $this->handle(function () use ($slug) {
			$wiki = $this->wikis->getBySlug($slug);
			return $this->siteData($wiki, $this->public->publicPages($wiki));
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/{slug}/page')]
	public function pageContent(string $slug, string $path): JSONResponse {
		return $this->handle(function () use ($slug, $path) {
			$wiki = $this->wikis->getBySlug($slug);
			return $this->pageData($this->public->publicPages($wiki), $path);
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/{slug}/file')]
	public function file(string $slug, string $path): Response {
		try {
			$wiki = $this->wikis->getBySlug($slug);
			return $this->fileResponse($this->public->publicPages($wiki), $path);
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/l/{token}', postfix: 'home')]
	public function linkHome(string $token): TemplateResponse {
		return $this->linkSite($token, '');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/l/{token}/{path}', requirements: ['path' => '.+'], postfix: 'page')]
	public function linkPage(string $token, string $path): Response {
		try {
			[, $pages] = $this->linkScope($token);
			$target = PublicService::resolve($pages, $path);
			if ($target['redirect']) {
				return $this->redirectTo('l/' . rawurlencode($token), $target['address']);
			}
		} catch (\Throwable) {
			// Locked or unknown: the link page answers for itself.
		}
		return $this->linkSite($token, $path);
	}

	/**
	 * @param string $site `s/{slug}` or `l/{token}`
	 */
	private function redirectTo(string $site, string $address): RedirectResponse {
		$base = rtrim($this->urlGenerator->linkToRoute('nextwiki.page.index'), '/') . '/' . $site . '/';
		$response = new RedirectResponse($base . implode('/', array_map('rawurlencode', explode('/', $address))));
		$response->setStatus(Http::STATUS_MOVED_PERMANENTLY);
		return $response;
	}

	/**
	 * Unlocks a link that has a password for this browser session.
	 */
	#[PublicPage]
	#[UseSession]
	#[BruteForceProtection(action: 'nextwiki_link')]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/link/{token}/unlock')]
	public function unlockLink(string $token, string $password): JSONResponse {
		try {
			$found = $this->links->find($token);
		} catch (\Throwable $e) {
			return $this->error($e);
		}
		if (!$this->links->checkPassword($found['link'], $password)) {
			$response = new JSONResponse(['error' => 'Wrong password'], Http::STATUS_FORBIDDEN);
			$response->throttle(['token' => $token]);
			return $response;
		}
		$this->session->set(self::sessionKey($token), true);
		return new JSONResponse(['unlocked' => true]);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/link/{token}/pages')]
	public function linkPages(string $token): JSONResponse {
		return $this->handle(function () use ($token) {
			[$wiki, $pages] = $this->linkScope($token);
			return $this->siteData($wiki, $pages);
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/link/{token}/page')]
	public function linkPageContent(string $token, string $path): JSONResponse {
		return $this->handle(function () use ($token, $path) {
			return $this->pageData($this->linkScope($token)[1], $path);
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/link/{token}/file')]
	public function linkFile(string $token, string $path): Response {
		try {
			return $this->fileResponse($this->linkScope($token)[1], $path, false);
		} catch (\Throwable $e) {
			return $this->error($e);
		}
	}

	/**
	 * The wiki and the pages a link shows, once any password was given.
	 *
	 * @return array{0: \OCA\NextWiki\Db\Wiki, 1: list<Page>}
	 * @throws NotFoundException
	 * @throws LinkLockedException
	 */
	private function linkScope(string $token): array {
		$found = $this->links->find($token);
		if ($found['link']['passwordHash'] !== null && $this->session->get(self::sessionKey($token)) !== true) {
			throw new LinkLockedException();
		}
		return [$found['wiki'], $this->public->linkPages($found['wiki'], $found['link']['folder'])];
	}

	private static function sessionKey(string $token): string {
		return 'nextwiki_link_' . $token;
	}

	private function linkSite(string $token, string $path): TemplateResponse {
		try {
			$found = $this->links->find($token);
		} catch (NotFoundException) {
			return $this->notFoundPage();
		}
		$locked = $found['link']['passwordHash'] !== null && $this->session->get(self::sessionKey($token)) !== true;
		// Don't show the wiki's name before the password is given.
		return $this->siteResponse('l', $token, $locked ? '' : $found['wiki']->getTitle(), $path, $locked);
	}

	/**
	 * @param list<Page> $pages
	 */
	private function siteData(\OCA\NextWiki\Db\Wiki $wiki, array $pages): array {
		return [
			'wiki' => ['title' => $wiki->getTitle(), 'homePage' => $this->homePage($wiki->getHomePage(), $pages)],
			'pages' => array_map(fn (Page $page) => $this->pageSummary($page), $pages),
			'files' => PublicService::visibleFiles($pages),
		];
	}

	/**
	 * @param list<Page> $pages
	 */
	private function pageData(array $pages, string $path): array {
		$page = PublicService::pageIn($pages, $path);
		return ['page' => $this->pageSummary($page), 'content' => $this->public->content($page)];
	}

	/**
	 * @param list<Page> $pages
	 */
	private function fileResponse(array $pages, string $path, bool $shared = true): Response {
		$file = $this->public->attachmentIn($pages, $path);
		$mime = $file['mime'];
		$inline = preg_match('#^(image/(png|jpe?g|gif|webp|avif|bmp)|application/pdf|audio/|video/|text/plain)#', $mime) === 1;
		$response = new DataDisplayResponse($file['content'], Http::STATUS_OK, [
			'Content-Type' => $inline ? $mime : 'application/octet-stream',
			'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode(basename($path)) . '"',
			'X-Content-Type-Options' => 'nosniff',
		]);
		$response->setETag($file['hash']);
		$response->cacheFor(3600, $shared);
		return $response;
	}

	private function site(string $slug, string $path): TemplateResponse {
		try {
			$wiki = $this->wikis->getBySlug($slug);
		} catch (NotFoundException) {
			return $this->notFoundPage();
		}
		return $this->siteResponse('s', $slug, $wiki->getTitle(), $path, false);
	}

	private function notFoundPage(): TemplateResponse {
		$response = new TemplateResponse('core', '404', [], 'guest');
		$response->setStatus(Http::STATUS_NOT_FOUND);
		return $response;
	}

	/**
	 * @param 's'|'l' $kind the public site or a share link
	 */
	private function siteResponse(string $kind, string $key, string $title, string $path, bool $locked): TemplateResponse {
		$this->initialState->provideInitialState('public', [
			'kind' => $kind,
			'slug' => $key,
			'title' => $title,
			'path' => $path,
			'locked' => $locked,
		]);
		Util::addScript(Application::APP_ID, 'nextwiki-public');
		Util::addStyle(Application::APP_ID, 'nextwiki-public');
		$response = new PublicTemplateResponse(Application::APP_ID, 'public');
		$response->setHeaderTitle($title !== '' ? $title : 'NextWiki');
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
			'address' => PublicService::address($page),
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
		if ($e instanceof LinkLockedException) {
			return new JSONResponse(['error' => 'This link needs a password', 'locked' => true], Http::STATUS_UNAUTHORIZED);
		}
		if ($e instanceof NotFoundException || $e instanceof \OCP\Files\NotFoundException || $e instanceof \InvalidArgumentException) {
			// Same answer for missing and private pages, so visitors can't probe.
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$this->logger->error('NextWiki public site error: ' . $e->getMessage(), ['exception' => $e]);
		return new JSONResponse(['error' => 'Something went wrong'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}
}

