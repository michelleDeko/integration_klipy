<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

$requirements = [
	'apiVersion' => 'v1',
	//	'token' => '^[a-z0-9]{4,30}$',
];

return [
	'routes' => [
		['name' => 'config#setAdminConfig', 'url' => '/admin-config', 'verb' => 'PUT'],
		['name' => 'config#setSensitiveAdminConfig', 'url' => '/admin-config/sensitive', 'verb' => 'PUT'],
		['name' => 'config#setUserConfig', 'url' => '/config', 'verb' => 'PUT'],
		// not used for now
		['name' => 'klipyAPI#getGifFromId', 'url' => '/gif/{gifId}', 'verb' => 'GET'],
		['name' => 'klipyAPI#getGifFromDirectUrl', 'url' => '/gif/direct/{gifId}/{hash}/{sub1}/{sub2}/{fileBase}/{fileExt}', 'verb' => 'GET'],
		['name' => 'klipyAPI#privateGetGifFromDirectUrl', 'url' => '/private/gif/direct/{gifId}/{hash}/{sub1}/{sub2}/{fileBase}/{fileExt}', 'verb' => 'GET'],
	],
	'ocs' => [
		['name' => 'klipyAPI#getTrendingGifs', 'url' => '/api/{apiVersion}/gifs/trending', 'verb' => 'GET', 'requirements' => $requirements],
		['name' => 'klipyAPI#searchGifs', 'url' => '/api/{apiVersion}/gifs/search', 'verb' => 'GET', 'requirements' => $requirements],
	],
];
