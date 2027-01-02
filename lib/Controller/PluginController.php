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
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Lists and serves the plugins an admin installed with occ, for signed-in
 * users of the wiki app.
 */
class PluginController extends Controller {
	public function __construct(
		IRequest $request,
		private PluginStore $plugins,
		private IURLGenerator $urls,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/plugins')]
	public function index(): JSONResponse {
		$list = array_map(function (array $plugin) {
			$base = '/apps/' . Application::APP_ID . '/plugins/' . rawurlencode($plugin['id']);
			$version = substr($plugin['sha256'], 0, 12);
			return [
				'id' => $plugin['id'],
				'name' => $plugin['name'],
				'version' => $plugin['version'],
				'integrity' => $plugin['integrity'],
				'kind' => $plugin['kind'],
				'script' => $this->urls->getWebroot() . '/index.php' . $base . '/plugin.js?v=' . $version,
				'style' => $plugin['hasStyle'] ? $this->urls->getWebroot() . '/index.php' . $base . '/plugin.css?v=' . $version : null,
			];
		}, $this->plugins->list());
		return new JSONResponse(['plugins' => $list]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/plugins/{id}/plugin.{kind}', requirements: ['kind' => 'js|css'])]
	public function file(string $id, string $kind): Response {
		try {
			$content = $this->plugins->file($id, $kind);
		} catch (NotFoundException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$response = new DataDisplayResponse($content, Http::STATUS_OK, [
			'Content-Type' => $kind === 'js' ? 'text/javascript; charset=utf-8' : 'text/css; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
		]);
		// The URL carries the file's hash, so a new install gets a new URL.
		$response->cacheFor(7 * 24 * 3600);
		return $response;
	}
}
