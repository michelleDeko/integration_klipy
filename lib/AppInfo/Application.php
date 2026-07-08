<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\AppInfo;

use OCA\Klipy\Capabilities;
use OCA\Klipy\Listener\KlipyReferenceListener;
use OCA\Klipy\Reference\KlipyReferenceProvider;
use OCA\Klipy\Search\KlipySearchGifsProvider;

use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\IConfig;

class Application extends App implements IBootstrap {

	public const APP_ID = 'integration_klipy';
	// Klipy content safety filter level, one of: off, low, medium, high
	public const DEFAULT_CONTENT_FILTER = 'high';

	private IConfig $config;

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);

		$container = $this->getContainer();
		$this->config = $container->query(IConfig::class);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerCapability(Capabilities::class);

		$adminSearchGifsEnabled = $this->config->getAppValue(Application::APP_ID, 'search_gifs_enabled', '1') === '1';
		$adminLinkPreviewEnabled = $this->config->getAppValue(Application::APP_ID, 'link_preview_enabled', '1') === '1';
		$apiKey = $this->config->getAppValue(Application::APP_ID, 'api_key');

		if ($adminSearchGifsEnabled && $apiKey !== '') {
			$context->registerSearchProvider(KlipySearchGifsProvider::class);
		}

		if ($adminLinkPreviewEnabled && $apiKey !== '') {
			$context->registerReferenceProvider(KlipyReferenceProvider::class);
			$context->registerEventListener(RenderReferenceEvent::class, KlipyReferenceListener::class);
		}
	}

	public function boot(IBootContext $context): void {
	}
}
