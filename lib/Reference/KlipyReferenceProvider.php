<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Reference;

use OC\Collaboration\Reference\LinkReferenceProvider;
use OCA\Klipy\AppInfo\Application;
use OCA\Klipy\Service\KlipyAPIService;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Collaboration\Reference\ADiscoverableReferenceProvider;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\IReferenceManager;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;
use OCP\Collaboration\Reference\Reference;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;

class KlipyReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider {

	private const RICH_OBJECT_TYPE = Application::APP_ID . '_gif';

	public function __construct(
		private KlipyAPIService $klipyAPIService,
		private IAppConfig $appConfig,
		private IConfig $config,
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
		private IReferenceManager $referenceManager,
		// TODO replace with OCP\Collaboration\Reference\LinkReferenceProvider when we drop support for NC 28
		private LinkReferenceProvider $linkReferenceProvider,
		private ?string $userId,
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function getId(): string {
		return 'klipy-gif';
	}

	/**
	 * @inheritDoc
	 */
	public function getTitle(): string {
		return $this->l10n->t('GIF picker (by Klipy)');
	}

	/**
	 * @inheritDoc
	 */
	public function getOrder(): int {
		return 10;
	}

	/**
	 * @inheritDoc
	 */
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')
		);
	}

	/**
	 * @inheritDoc
	 */
	public function getSupportedSearchProviderIds(): array {
		return ['klipy-search-gifs'];
	}

	/**
	 * @inheritDoc
	 */
	public function matchReference(string $referenceText): bool {
		$adminLinkPreviewEnabled = $this->appConfig->getAppValueString('link_preview_enabled', '1') === '1';
		if (!$adminLinkPreviewEnabled) {
			return false;
		}
		if ($this->userId !== null) {
			$userLinkPreviewEnabled = $this->config->getUserValue($this->userId, Application::APP_ID, 'link_preview_enabled', '1') === '1';
			if (!$userLinkPreviewEnabled) {
				return false;
			}
		}
		return $this->getGifId($referenceText) !== null;
	}

	/**
	 * @inheritDoc
	 */
	public function resolveReference(string $referenceText): ?IReference {
		if (!$this->matchReference($referenceText)) {
			return null;
		}

		$gifId = $this->getGifId($referenceText);
		if ($gifId !== null) {
			$gifInfo = $this->klipyAPIService->getGifInfo($gifId);
			$reference = new Reference($referenceText);
			if (
				!isset($gifInfo['error'])
				&& isset($gifInfo['slug'], $gifInfo['file'])
				&& $this->klipyAPIService->getGifDirectUrl($gifInfo) !== ''
			) {
				$reference->setTitle($gifInfo['title'] ?? 'Unknown title');
				$reference->setDescription($gifInfo['slug'] ?? $gifId);
				$imageUrl = $this->klipyAPIService->getGifProxiedUrl($gifInfo);
				$reference->setImageUrl($imageUrl);

				$gifInfo['proxied_url'] = $imageUrl;
				$gifInfo['image_gif'] = true;
				$reference->setRichObject(
					self::RICH_OBJECT_TYPE,
					$gifInfo,
				);
			} else {
				$reference->setDescription($this->l10n->t('GIF not found'));
			}
			return $reference;
		}
		// fallback to opengraph
		return $this->linkReferenceProvider->resolveReference($referenceText);
	}

	/**
	 * Extract the Klipy GIF slug from a supported link.
	 * The whole slug (e.g. "hello-hi-662") is the identifier used by the Klipy items endpoint.
	 *
	 * @param string $url
	 * @return string|null
	 */
	private function getGifId(string $url): ?string {
		// https://klipy.com/gifs/hello-hi-662
		if (preg_match('/^(?:https?:\/\/)?(?:www\.)?klipy\.com\/gifs\/([^\/?&#]+)$/i', $url, $matches)) {
			return $matches[1];
		}

		return null;
	}

	/**
	 * We use the userId here because when connecting/disconnecting from the GitHub account,
	 * we want to invalidate all the user cache and this is only possible with the cache prefix
	 * @inheritDoc
	 */
	public function getCachePrefix(string $referenceId): string {
		return $this->userId ?? '';
	}

	/**
	 * We don't use the userId here but rather a reference unique id
	 * @inheritDoc
	 */
	public function getCacheKey(string $referenceId): ?string {
		$gifId = $this->getGifId($referenceId);
		if ($gifId !== null) {
			return $gifId;
		}

		return $referenceId;
	}

	/**
	 * @param string $userId
	 * @return void
	 */
	public function invalidateUserCache(string $userId): void {
		$this->referenceManager->invalidateCache($userId);
	}
}
