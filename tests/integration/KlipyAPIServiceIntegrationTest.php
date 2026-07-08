<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Tests\Integration;

use OCA\Klipy\AppInfo\Application;
use OCA\Klipy\Service\KlipyAPIService;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Security\ICrypto;
use OCP\Server;
use PHPUnit\Framework\Attributes\Group;
use Test\TestCase;

#[Group('DB')]
class KlipyAPIServiceIntegrationTest extends TestCase {

	private KlipyAPIService $service;
	private IAppConfig $appConfig;
	private ICrypto $crypto;
	private ?string $apiKey;

	protected function setUp(): void {
		parent::setUp();

		$this->apiKey = getenv('KLIPY_API_KEY') ?: null;

		$app = new Application();
		$this->appConfig = $app->getContainer()->get(IAppConfig::class);
		$this->crypto = Server::get(ICrypto::class);

		if ($this->apiKey !== null) {
			$encryptedKey = $this->crypto->encrypt($this->apiKey);
			$this->appConfig->setAppValueString('api_key', $encryptedKey);
		}

		$this->service = Server::get(KlipyAPIService::class);
	}

	protected function tearDown(): void {
		$this->appConfig->deleteAppValue('api_key');
		parent::tearDown();
	}

	private function requireApiKey(): void {
		if ($this->apiKey === null) {
			$this->markTestSkipped('KLIPY_API_KEY not set');
		}
	}

	public function testSearchGifsPagination(): void {
		$this->requireApiKey();

		// Klipy clamps per_page to a minimum of 8
		$page1 = $this->service->searchGifs('funny', 0, 8);
		$page2 = $this->service->searchGifs('funny', 8, 8);

		$this->assertIsArray($page1);
		$this->assertIsArray($page2);
		$this->assertNotEmpty($page1);
		$this->assertNotEmpty($page2);

		// Verify response structure
		$gif = $page1[0];
		$this->assertArrayHasKey('id', $gif);
		$this->assertArrayHasKey('title', $gif);
		$this->assertArrayHasKey('slug', $gif);
		$this->assertArrayHasKey('file', $gif);
		$this->assertNotEquals('', $this->service->getGifDirectUrl($gif));

		$slugs1 = array_column($page1, 'slug');
		$slugs2 = array_column($page2, 'slug');
		$this->assertNotEquals($slugs1, $slugs2, 'Paginated results should return different GIFs');
	}

	public function testTrendingGifsPagination(): void {
		$this->requireApiKey();

		$page1 = $this->service->getTrendingGifs(0, 8);
		$page2 = $this->service->getTrendingGifs(8, 8);

		$this->assertIsArray($page1);
		$this->assertIsArray($page2);
		$this->assertNotEmpty($page1);
		$this->assertNotEmpty($page2);

		// Verify response structure
		$gif = $page1[0];
		$this->assertArrayHasKey('id', $gif);
		$this->assertArrayHasKey('slug', $gif);
		$this->assertArrayHasKey('file', $gif);

		$slugs1 = array_column($page1, 'slug');
		$slugs2 = array_column($page2, 'slug');
		$this->assertNotEquals($slugs1, $slugs2, 'Paginated trending results should return different GIFs');
	}

	public function testGetGifFromId(): void {
		$this->requireApiKey();

		$searchResults = $this->service->searchGifs('hello', 0, 8);
		$this->assertNotEmpty($searchResults);
		$slug = $searchResults[0]['slug'];

		$result = $this->service->getGifFromId($slug);
		$this->assertNotNull($result);
		$this->assertArrayHasKey('body', $result);
		$this->assertArrayHasKey('headers', $result);
		$this->assertNotEmpty($result['body']);

		$headers = $result['headers'];
		$contentType = $headers['Content-Type'] ?? $headers['content-type'] ?? null;
		$this->assertNotNull($contentType, 'Response should have a Content-Type header');
	}

	public function testGetGifFromDirectUrl(): void {
		$this->requireApiKey();

		$searchResults = $this->service->searchGifs('wave', 0, 8);
		$this->assertNotEmpty($searchResults);
		$gif = $searchResults[0];
		$slug = $gif['slug'];
		$mediaUrl = $this->service->getGifDirectUrl($gif);
		$this->assertNotEquals('', $mediaUrl);

		$urlInfo = KlipyAPIService::getGifUrlInfo($mediaUrl);
		$this->assertNotNull($urlInfo, 'Should be able to parse the GIF URL');

		$result = $this->service->getGifFromDirectUrl(
			$slug,
			$urlInfo['hash'],
			$urlInfo['sub1'],
			$urlInfo['sub2'],
			$urlInfo['fileName'],
		);
		$this->assertArrayHasKey('body', $result);
		$this->assertArrayHasKey('headers', $result);
		$this->assertNotEmpty($result['body']);
	}

	public function testInvalidApiKey(): void {
		$encryptedKey = $this->crypto->encrypt('invalid_api_key_12345');
		$this->appConfig->setAppValueString('api_key', $encryptedKey);

		$service = Server::get(KlipyAPIService::class);
		$result = $service->searchGifs('cat', 0, 5);

		$this->assertIsArray($result);
		$this->assertArrayHasKey('error', $result);
	}

	public function testEmptyApiKey(): void {
		$this->appConfig->setAppValueString('api_key', '');

		$service = Server::get(KlipyAPIService::class);
		$result = $service->searchGifs('cat', 0, 5);

		$this->assertIsArray($result);
		$this->assertArrayHasKey('error', $result);
	}
}
