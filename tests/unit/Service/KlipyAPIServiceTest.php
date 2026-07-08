<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Tests;

use OCA\Klipy\AppInfo\Application;
use OCA\Klipy\Service\KlipyAPIService;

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
}
