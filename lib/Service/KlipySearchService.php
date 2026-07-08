<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Klipy\Service;

use OCP\Search\SearchResultEntry;

/**
 * Service to make requests to Klipy REST API
 */
class KlipySearchService {

	public function __construct(
		string $appName,
		private KlipyAPIService $klipyAPIService,
	) {
	}

	/**
	 * @param array $entry
	 * @param bool $private
	 * @return SearchResultEntry
	 */
	public function getSearchResultFromAPIEntry(array $entry, bool $private = false): SearchResultEntry {
		return new SearchResultEntry(
			$this->getThumbnailUrl($entry, $private),
			$this->getMainText($entry),
			$this->getSubline($entry),
			$this->getLinkToKlipy($entry),
			$this->getIcon($entry),
			false
		);
	}

	/**
	 * @param array $entry
	 * @return string
	 */
	private function getMainText(array $entry): string {
		return $entry['title'] ?? 'Unknown title';
	}

	/**
	 * @param array $entry
	 * @return string
	 */
	private function getSubline(array $entry): string {
		return $entry['slug'] ?? '';
	}

	/**
	 * Klipy items do not expose a public page URL, so we build one from the slug.
	 * This is the text inserted into documents and resolved back by the reference provider.
	 *
	 * @param array $entry
	 * @return string
	 */
	private function getLinkToKlipy(array $entry): string {
		return isset($entry['slug'])
			? 'https://klipy.com/gifs/' . $entry['slug']
			: '';
	}

	/**
	 * @param array $entry
	 * @return string
	 */
	private function getIcon(array $entry): string {
		return '';
	}

	/**
	 * @param array $entry
	 * @param bool $private
	 * @return string
	 */
	private function getThumbnailUrl(array $entry, bool $private): string {
		return $this->klipyAPIService->getGifProxiedUrl($entry, 'sm', $private);
	}
}
