<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Settings;

use OCA\Klipy\AppInfo\Application;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IAppConfig;
use OCP\AppFramework\Services\IInitialState;
use OCP\Security\ICrypto;
use OCP\Settings\ISettings;
use Psr\Log\LoggerInterface;

class Admin implements ISettings {

	public function __construct(
		private IAppConfig $appConfig,
		private ICrypto $crypto,
		private IInitialState $initialStateService,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return TemplateResponse
	 */
	public function getForm(): TemplateResponse {
		$apiKey = $this->appConfig->getAppValueString('api_key');
		if ($apiKey !== '') {
			try {
				$apiKey = $this->crypto->decrypt($apiKey);
			} catch (\Exception $e) {
				// Every app's admin section is rendered by the same controller, so
				// throwing here does not just break ours: it makes the whole
				// "Connected accounts" page fail. Treat an undecryptable key as unset.
				$this->logger->warning('Could not decrypt the Klipy API key, treating it as unset', [
					'exception' => $e,
					'app' => Application::APP_ID,
				]);
				$apiKey = '';
			}
		}

		$linkPreviewEnabled = $this->appConfig->getAppValueString('link_preview_enabled', '1') === '1';
		$searchEnabled = $this->appConfig->getAppValueString('search_gifs_enabled', '1') === '1';
		$contentFilter = $this->appConfig->getAppValueString('content_filter', Application::DEFAULT_CONTENT_FILTER, lazy: true) ?: Application::DEFAULT_CONTENT_FILTER;

		$adminConfig = [
			'api_key' => $apiKey === '' ? '' : 'dummyApiKey',
			'link_preview_enabled' => $linkPreviewEnabled,
			'search_gifs_enabled' => $searchEnabled,
			'content_filter' => $contentFilter,
		];
		$this->initialStateService->provideInitialState('admin-config', $adminConfig);

		return new TemplateResponse(Application::APP_ID, 'adminSettings');
	}

	public function getSection(): string {
		return 'connected-accounts';
	}

	public function getPriority(): int {
		return 10;
	}
}
