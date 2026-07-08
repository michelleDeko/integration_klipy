<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Controller;

use OCA\Klipy\Service\KlipyAPIService;
use OCA\Klipy\Service\KlipySearchService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;

use OCP\IRequest;
use OCP\Search\SearchResultEntry;

class KlipyAPIController extends OCSController {

	public function __construct(
		string $appName,
		IRequest $request,
		private KlipyAPIService $klipyAPIService,
		private KlipySearchService $klipySearchService,
		?string $userId,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Get gif content
	 * @param string $gifId The Klipy GIF slug
	 * @param string $preferredVersion One of 'hd', 'md', 'sm'
	 * @return DataDisplayResponse The gif image content
	 * @throws \Exception
	 */
	#[PublicPage]
	public function getGifFromId(string $gifId, string $preferredVersion = 'hd'): DataDisplayResponse {
		$gif = $this->klipyAPIService->getGifFromId($gifId, $preferredVersion);
		if ($gif !== null && isset($gif['body'], $gif['headers'])) {
			$response = new DataDisplayResponse(
				$gif['body'],
				Http::STATUS_OK,
				['Content-Type' => $gif['headers']['Content-Type'][0] ?? 'image/gif']
			);
			$response->cacheFor(60 * 60 * 24, false, true);
			return $response;
		}
		return new DataDisplayResponse('', Http::STATUS_NOT_FOUND);
	}

	/**
	 * Get gif content
	 * Used by the top-right unified search because we can't inject the request token to pass the CSRF check
	 *
	 * @param string $gifId
	 * @param string $hash
	 * @param string $sub1
	 * @param string $sub2
	 * @param string $fileBase
	 * @param string $fileExt
	 * @return DataDisplayResponse The gif image content
	 * @throws \Exception
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function privateGetGifFromDirectUrl(string $gifId, string $hash, string $sub1, string $sub2, string $fileBase, string $fileExt): DataDisplayResponse {
		return $this->getGifFromDirectUrl($gifId, $hash, $sub1, $sub2, $fileBase, $fileExt);
	}

	/**
	 * Get gif content
	 * Used by the reference widget and the picker component
	 * Public because the picker can be used in public pages
	 *
	 * @param string $gifId
	 * @param string $hash
	 * @param string $sub1
	 * @param string $sub2
	 * @param string $fileBase
	 * @param string $fileExt
	 * @return DataDisplayResponse The gif image content
	 * @throws \Exception
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function getGifFromDirectUrl(string $gifId, string $hash, string $sub1, string $sub2, string $fileBase, string $fileExt): DataDisplayResponse {
		$fileName = $fileExt === '' ? $fileBase : $fileBase . '.' . $fileExt;
		$gif = $this->klipyAPIService->getGifFromDirectUrl($gifId, $hash, $sub1, $sub2, $fileName);
		if (isset($gif['body'], $gif['headers'])) {
			$response = new DataDisplayResponse(
				$gif['body'],
				Http::STATUS_OK,
				['Content-Type' => $gif['headers']['Content-Type'][0] ?? 'image/gif']
			);
			$response->cacheFor(60 * 60 * 24, false, true);
			return $response;
		}
		return new DataDisplayResponse('', Http::STATUS_NOT_FOUND);
	}

	/**
	 * @param int $cursor
	 * @param int $limit
	 * @return DataResponse
	 */
	#[PublicPage]
	public function getTrendingGifs(int $cursor = 0, int $limit = 10): DataResponse {
		$gifs = $this->klipyAPIService->getTrendingGifs($cursor, $limit);
		if (isset($gifs['error'])) {
			$statusCode = $gifs['statusCode'] ?? Http::STATUS_BAD_REQUEST;
			return new DataResponse($gifs, $statusCode);
		}

		$formattedEntries = array_map(function (array $gif): SearchResultEntry {
			return $this->klipySearchService->getSearchResultFromAPIEntry($gif);
		}, $gifs);
		$responseData = [
			'entries' => $formattedEntries,
			'cursor' => $cursor + count($formattedEntries),
		];
		$response = new DataResponse($responseData);
		$response->cacheFor(60 * 60 * 24, false, true);
		return $response;
	}

	/**
	 * @param string $term
	 * @param int $cursor
	 * @param int $limit
	 * @return DataResponse
	 */
	#[PublicPage]
	public function searchGifs(string $term, int $cursor = 0, int $limit = 10): DataResponse {
		$gifs = $this->klipyAPIService->searchGifs($term, $cursor, $limit);
		if (isset($gifs['error'])) {
			$statusCode = $gifs['statusCode'] ?? Http::STATUS_BAD_REQUEST;
			return new DataResponse($gifs, $statusCode);
		}

		$formattedEntries = array_map(function (array $gif): SearchResultEntry {
			return $this->klipySearchService->getSearchResultFromAPIEntry($gif);
		}, $gifs);
		$responseData = [
			'entries' => $formattedEntries,
			'cursor' => $cursor + count($formattedEntries),
		];
		$response = new DataResponse($responseData);
		$response->cacheFor(60 * 60 * 24, false, true);
		return $response;
	}
}
