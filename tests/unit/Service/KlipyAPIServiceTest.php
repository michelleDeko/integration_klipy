<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Tests;

use OCA\Klipy\AppInfo\Application;
use OCA\Klipy\Service\KlipyAPIService;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

class KlipyAPIServiceTest extends \PHPUnit\Framework\TestCase {

	public function testDummy() {
		$app = new Application();
		$this->assertEquals('integration_klipy', $app::APP_ID);
	}

	public function testGetGifUrlInfoParsesStaticUrl() {
		$expecteds = [
			// mediaUrl => hash, sub1, sub2, fileName
			[
				'https://static.klipy.com/ii/935d7ab9d8c6202580a668421940ec81/14/af/um0L4dFH.gif',
				['hash' => '935d7ab9d8c6202580a668421940ec81', 'sub1' => '14', 'sub2' => 'af', 'fileName' => 'um0L4dFH.gif'],
			],
		];

		foreach ($expecteds as $expected) {
			$mediaUrl = $expected[0];
			$expected = $expected[1];
			$result = KlipyAPIService::getGifUrlInfo($mediaUrl);
			$this->assertEquals($expected, $result);
		}
	}

	public function testGetGifUrlInfoRejectsForeignHost() {
		// Only static.klipy.com URLs are accepted (avoids SSRF via the proxy)
		$this->assertNull(KlipyAPIService::getGifUrlInfo('https://evil.example.com/ii/abc/12/34/x.gif'));
		$this->assertNull(KlipyAPIService::getGifUrlInfo('https://static.klipy.com/other/path.gif'));
	}

	/**
	 * The content filter is stored lazily, so it has to be read lazily: the server
	 * only loads lazy values for a lazy read. The API key is read in
	 * Application::register() on every request and stays non-lazy.
	 */
	public function testContentFilterIsReadLazilyAndTheApiKeyIsNot(): void {
		$stored = [
			'content_filter' => ['value' => 'medium', 'lazy' => true],
			'api_key' => ['value' => 'ciphertext', 'lazy' => false],
		];
		$reads = [];
		$appConfig = $this->createMock(IAppConfig::class);
		// the untyped method ignores lazy values
		$appConfig->expects($this->never())->method('getAppValue');
		$appConfig->method('getAppValueString')
			->willReturnCallback(function (string $key, string $default = '', bool $lazy = false) use ($stored, &$reads): string {
				$reads[] = [$key, $lazy];
				if (!isset($stored[$key]) || ($stored[$key]['lazy'] && !$lazy)) {
					return $default;
				}
				return $stored[$key]['value'];
			});

		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->willReturnMap([['ciphertext', '', 'the-real-key']]);

		$urls = [];
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn('{"result":true,"data":{"data":[]}}');
		$client = $this->createMock(IClient::class);
		$client->method('get')
			->willReturnCallback(function (string $url) use (&$urls, $response): IResponse {
				$urls[] = $url;
				return $response;
			});
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$service = new KlipyAPIService(
			$this->createMock(LoggerInterface::class),
			$this->createMock(IL10N::class),
			$appConfig,
			$this->createMock(IURLGenerator::class),
			$crypto,
			$clientService,
		);

		$this->assertSame([], $service->searchGifs('cats'));
		$this->assertSame([], $service->getTrendingGifs());

		$this->assertCount(2, $urls);
		foreach ($urls as $url) {
			// the API key is a path segment of the Klipy API URL
			$this->assertStringStartsWith('https://api.klipy.com/api/v1/the-real-key/gifs/', $url);
			parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
			$this->assertSame('medium', $query['content_filter']);
		}
		$this->assertSame([
			['content_filter', true],
			['api_key', false],
			['content_filter', true],
			['api_key', false],
		], $reads);
	}
}
