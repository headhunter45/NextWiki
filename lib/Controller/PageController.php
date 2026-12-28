<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Controller;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Service\PluginStore;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\Util;

/**
 * Serves the single-page app. Every client-side route maps to this page.
 */
class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private PluginStore $plugins,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		return $this->app();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/w/{wikiId}', postfix: 'wiki')]
	public function wiki(int $wikiId): TemplateResponse {
		return $this->app();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/w/{wikiId}/{path}', requirements: ['path' => '.+'], postfix: 'page')]
	public function page(int $wikiId, string $path): TemplateResponse {
		return $this->app();
	}

	private function app(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'nextwiki-main');
		Util::addStyle(Application::APP_ID, 'nextwiki-main');
		$response = new TemplateResponse(Application::APP_ID, 'main');
		$csp = new ContentSecurityPolicy();
		// Notes often embed images from the web.
		$csp->addAllowedImageDomain('*');
		// Admin-installed plugins may evaluate expressions the way they do in
		// Obsidian (Plan B Extensions does for :if conditions), which needs eval.
		// Only allowed on the wiki page, and only when a plugin is installed.
		// Nextcloud 35 removed allowEvalScript and no longer allows eval at all,
		// so there plugins have to do without it.
		if ($this->plugins->list() !== [] && method_exists($csp, 'allowEvalScript')) {
			$csp->allowEvalScript(true);
		}
		$response->setContentSecurityPolicy($csp);
		return $response;
	}
}
