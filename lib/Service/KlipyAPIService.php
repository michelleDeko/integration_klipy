<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Service;

use Exception;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use OCA\Klipy\AppInfo\Application;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service to make requests to the Klipy REST API
 *
 * Klipy API reference: https://docs.klipy.com/gifs-api
 * Base URL: https://api.klipy.com/api/v1/{app_key}/gifs/{endpoint}
 * (the API key is part of the URL path, not a query parameter)
 */
class KlipyAPIService {
	private IClient $client;

	/** Base URL of the Klipy API (the app key is appended as a path segment) */
	private const API_BASE_URL = 'https://api.klipy.com/api/v1/';

	/** CDN host serving the actual GIF media files */
	private const STATIC_HOST = 'static.klipy.com';

	/** Available quality levels, ordered from best to smallest */
	private const QUALITIES = ['hd', 'md', 'sm'];

	/** Klipy requires per_page to be between these bounds */
	private const MIN_PER_PAGE = 8;
	private const MAX_PER_PAGE = 50;

	public function __construct(
		private LoggerInterface $logger,
		private IL10N $l10n,
		private IAppConfig $appConfig,
		private IURLGenerator $urlGenerator,
		private ICrypto $crypto,
		IClientService $clientService,
	) {
		$this->client = $clientService->newClient();
	}

	/**
	 * Get the direct (static.klipy.com) media URL of a Klipy GIF item for a given quality/format.
	 * Falls back to any available quality if the preferred one is missing.
	 *
	 * @param array $gifInfo A Klipy GIF item (contains a 'file' map)
	 * @param string $preferredQuality One of 'hd', 'md', 'sm'
	 * @param string $format One of 'gif', 'webp', 'jpg', 'mp4', 'webm'
	 * @return string The direct media URL or '' if none found
	 */
	public function getGifDirectUrl(array $gifInfo, string $preferredQuality = 'hd', string $format = 'gif'): string {
		if (!isset($gifInfo['file']) || !is_array($gifInfo['file'])) {
			return '';
		}
		$file = $gifInfo['file'];
		// try the preferred quality first, then the rest in descending order
		$qualities = array_merge([$preferredQuality], self::QUALITIES);
		foreach ($qualities as $quality) {
			if (isset($file[$quality][$format]['url']) && is_string($file[$quality][$format]['url'])) {
				return $file[$quality][$format]['url'];
			}
		}
		// last resort: any quality that has the requested format
		foreach ($file as $formats) {
			if (isset($formats[$format]['url']) && is_string($formats[$format]['url'])) {
				return $formats[$format]['url'];
			}
		}
		return '';
	}

	/**
	 * Build a URL pointing to this Nextcloud instance that proxies a Klipy GIF.
	 * Proxying avoids leaking user IP addresses to Klipy and works around the CSP.
	 *
	 * @param array $gifInfo A Klipy GIF item
	 * @param string $preferredQuality One of 'hd', 'md', 'sm'
	 * @param bool $private Whether to use the private (CSRF-less) proxy route
	 * @return string
	 */
	public function getGifProxiedUrl(array $gifInfo, string $preferredQuality = 'hd', bool $private = false): string {
		$mediaUrl = $this->getGifDirectUrl($gifInfo, $preferredQuality, 'gif');
		if ($mediaUrl === '') {
			return '';
		}
		$urlInfo = self::getGifUrlInfo($mediaUrl);
		if ($urlInfo === null) {
			return '';
		}
		$route = $private
			? Application::APP_ID . '.klipyAPI.privateGetGifFromDirectUrl'
			: Application::APP_ID . '.klipyAPI.getGifFromDirectUrl';
		// Split the file name into base + extension so the extension (and not a
		// trailing ".gif") is the last URL segment, which the router would otherwise
		// interpret as a response format.
		$dotPos = strrpos($urlInfo['fileName'], '.');
		$fileBase = $dotPos === false ? $urlInfo['fileName'] : substr($urlInfo['fileName'], 0, $dotPos);
		$fileExt = $dotPos === false ? 'gif' : substr($urlInfo['fileName'], $dotPos + 1);
		return $this->urlGenerator->linkToRouteAbsolute(
			$route,
			[
				'gifId' => (string)($gifInfo['slug'] ?? $gifInfo['id'] ?? ''),
				'hash' => $urlInfo['hash'],
				'sub1' => $urlInfo['sub1'],
				'sub2' => $urlInfo['sub2'],
				'fileBase' => $fileBase,
				'fileExt' => $fileExt,
			]
		);
	}

	/**
	 * Parse a static.klipy.com media URL into its path components.
	 * Only URLs served from the Klipy static host are accepted (avoids SSRF via the proxy).
	 *
	 * Example:
	 *   https://static.klipy.com/ii/935d7ab9d8c6202580a668421940ec81/14/af/um0L4dFH.gif
	 *   => ['hash' => '935d...ec81', 'sub1' => '14', 'sub2' => 'af', 'fileName' => 'um0L4dFH.gif']
	 *
	 * @param string $mediaUrl
	 * @return array|null
	 */
	public static function getGifUrlInfo(string $mediaUrl): ?array {
		$parsedUrl = parse_url($mediaUrl);
		if (!isset($parsedUrl['host'], $parsedUrl['path'])) {
			return null;
		}
		if (strcasecmp($parsedUrl['host'], self::STATIC_HOST) !== 0) {
			return null;
		}
		// path is /ii/{hash}/{sub1}/{sub2}/{fileName}
		if (preg_match('#^/ii/([^/]+)/([^/]+)/([^/]+)/([^/]+)$#', $parsedUrl['path'], $matches)) {
			return [
				'hash' => $matches[1],
				'sub1' => $matches[2],
				'sub2' => $matches[3],
				'fileName' => $matches[4],
			];
		}
		return null;
	}

	/**
	 * Get a single GIF item by its slug (Klipy items endpoint).
	 *
	 * @param string $slug
	 * @return array The GIF item, or an array with an 'error' key
	 */
	public function getGifInfo(string $slug): array {
		$response = $this->request('items', ['slugs' => $slug]);
		if (isset($response['error'])) {
			return $response;
		}
		$items = $this->extractItems($response);
		foreach ($items as $item) {
			if (is_array($item) && ($item['slug'] ?? null) === $slug) {
				return $item;
			}
		}
		return $items[0] ?? ['error' => $this->l10n->t('GIF not found')];
	}

	/**
	 * Download a GIF image by its slug.
	 *
	 * @param string $slug
	 * @param string $preferredQuality One of 'hd', 'md', 'sm'
	 * @return array|null image data ('body' + 'headers') or null
	 * @throws Exception
	 */
	public function getGifFromId(string $slug, string $preferredQuality = 'hd'): ?array {
		$gifInfo = $this->getGifInfo($slug);
		if (isset($gifInfo['error'])) {
			return null;
		}
		$mediaUrl = $this->getGifDirectUrl($gifInfo, $preferredQuality, 'gif');
		if ($mediaUrl === '') {
			return null;
		}
		$gifResponse = $this->client->get($mediaUrl);
		return [
			'body' => $gifResponse->getBody(),
			'headers' => $gifResponse->getHeaders(),
		];
	}

	/**
	 * Download a GIF image directly from the Klipy static CDN using the parsed URL components.
	 *
	 * @param string $gifId (slug, only used for cache/route identity)
	 * @param string $hash
	 * @param string $sub1
	 * @param string $sub2
	 * @param string $fileName
	 * @return array image data ('body' + 'headers')
	 * @throws Exception
	 */
	public function getGifFromDirectUrl(string $gifId, string $hash, string $sub1, string $sub2, string $fileName): array {
		$gifUrl = 'https://' . self::STATIC_HOST . '/ii/'
			. rawurlencode($hash) . '/' . rawurlencode($sub1) . '/' . rawurlencode($sub2) . '/' . rawurlencode($fileName);
		$gifResponse = $this->client->get($gifUrl);
		return [
			'body' => $gifResponse->getBody(),
			'headers' => $gifResponse->getHeaders(),
		];
	}

	/**
	 * Search GIFs.
	 *
	 * @param string $query
	 * @param int $offset
	 * @param int $limit
	 * @return array list of GIF items, or an array with an 'error' key
	 */
	public function searchGifs(string $query, int $offset = 0, int $limit = 10): array {
		$perPage = $this->clampPerPage($limit);
		$params = [
			'q' => $query,
			'page' => $this->offsetToPage($offset, $perPage),
			'per_page' => $perPage,
			'content_filter' => $this->getContentFilter(),
		];
		$result = $this->request('search', $params);
		return $this->extractItemsOrError($result);
	}

	/**
	 * Get trending GIFs.
	 *
	 * @param int $offset
	 * @param int $limit
	 * @return array list of GIF items, or an array with an 'error' key
	 */
	public function getTrendingGifs(int $offset = 0, int $limit = 10): array {
		$perPage = $this->clampPerPage($limit);
		$params = [
			'page' => $this->offsetToPage($offset, $perPage),
			'per_page' => $perPage,
			'content_filter' => $this->getContentFilter(),
		];
		$result = $this->request('trending', $params);
		return $this->extractItemsOrError($result);
	}

	/**
	 * @return string The configured content safety filter (off, low, medium, high)
	 */
	private function getContentFilter(): string {
		return $this->appConfig->getAppValueString('content_filter', Application::DEFAULT_CONTENT_FILTER, lazy: true)
			?: Application::DEFAULT_CONTENT_FILTER;
	}

	/**
	 * @param int $limit
	 * @return int per_page value within Klipy's accepted bounds
	 */
	private function clampPerPage(int $limit): int {
		return max(self::MIN_PER_PAGE, min(self::MAX_PER_PAGE, $limit));
	}

	/**
	 * Klipy paginates with 1-based page numbers; convert an item offset to a page number.
	 *
	 * @param int $offset
	 * @param int $perPage
	 * @return int
	 */
	private function offsetToPage(int $offset, int $perPage): int {
		return intdiv(max(0, $offset), max(1, $perPage)) + 1;
	}

	/**
	 * Extract the list of GIF items from a Klipy response body.
	 * Klipy wraps paginated data as { result, data: { data: [...] } }.
	 *
	 * @param array $result
	 * @return array
	 */
	private function extractItems(array $result): array {
		if (isset($result['data']['data']) && is_array($result['data']['data'])) {
			return $result['data']['data'];
		}
		if (isset($result['data']) && is_array($result['data']) && array_is_list($result['data'])) {
			return $result['data'];
		}
		return [];
	}

	/**
	 * @param array $result
	 * @return array the item list, or the original array if it carries an 'error'
	 */
	private function extractItemsOrError(array $result): array {
		if (isset($result['error'])) {
			return $result;
		}
		return $this->extractItems($result);
	}

	/**
	 * Make an HTTP request to the Klipy API.
	 *
	 * @param string $endPoint The GIF endpoint to reach (e.g. 'search', 'trending', 'items')
	 * @param array $params Query parameters (key/val pairs)
	 * @param string $method HTTP method
	 * @return array decoded request result or error
	 */
	public function request(string $endPoint, array $params = [], string $method = 'GET'): array {
		try {
			$apiKey = $this->appConfig->getAppValueString('api_key');
			$apiKey = $apiKey === '' ? '' : $this->crypto->decrypt($apiKey);

			$url = self::API_BASE_URL . rawurlencode($apiKey) . '/gifs/' . $endPoint;
			$options = [
				'headers' => [
					'User-Agent' => 'Nextcloud Klipy integration',
				],
			];

			if (count($params) > 0) {
				if ($method === 'GET') {
					$url .= '?' . http_build_query($params);
				} else {
					$options['body'] = json_encode($params);
				}
			}

			if ($method === 'GET') {
				$response = $this->client->get($url, $options);
			} elseif ($method === 'POST') {
				$response = $this->client->post($url, $options);
			} elseif ($method === 'PUT') {
				$response = $this->client->put($url, $options);
			} elseif ($method === 'DELETE') {
				$response = $this->client->delete($url, $options);
			} else {
				return ['error' => $this->l10n->t('Bad HTTP method')];
			}
			$body = $response->getBody();
			$respCode = $response->getStatusCode();

			if ($respCode >= 400) {
				return ['error' => $this->l10n->t('Bad credentials'), 'statusCode' => $respCode];
			}
			$decoded = json_decode($body, true) ?: [];
			// Klipy signals logical errors with result:false
			if (isset($decoded['result']) && $decoded['result'] === false) {
				return [
					'error' => $decoded['message'] ?? $this->l10n->t('Klipy API error'),
					'body' => $decoded,
				];
			}
			return $decoded;
		} catch (ClientException|ServerException $e) {
			$responseBody = $e->getResponse()->getBody();
			$parsedResponseBody = json_decode($responseBody, true);
			$statusCode = $e->getResponse()->getStatusCode();
			if ($statusCode === 404) {
				$this->logger->debug('Klipy API error : ' . $e->getMessage(), ['response_body' => $responseBody, 'app' => Application::APP_ID]);
			} else {
				$this->logger->warning('Klipy API error : ' . $e->getMessage(), ['response_body' => $responseBody, 'app' => Application::APP_ID]);
			}
			return [
				'error' => $e->getMessage(),
				'body' => $parsedResponseBody,
				'statusCode' => $statusCode,
			];
		} catch (Exception|Throwable $e) {
			$this->logger->warning('Klipy API error : ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return ['error' => $e->getMessage()];
		}
	}
}
