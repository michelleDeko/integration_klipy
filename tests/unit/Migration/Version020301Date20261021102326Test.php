<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Tests\Migration;

use OCA\Klipy\AppInfo\Application;
use OCA\Klipy\Migration\Version020301Date20261021102326;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class Version020301Date20261021102326Test extends TestCase {

	public function testOnlyTheContentFilterIsMarkedLazy(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('updateLazy')
			->with(Application::APP_ID, 'content_filter', true)
			->willReturn(true);

		$migration = new Version020301Date20261021102326($appConfig);
		$migration->postSchemaChange($this->createMock(IOutput::class), static fn () => null, []);
	}
}
