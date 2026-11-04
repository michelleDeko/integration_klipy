/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const axiosMock = vi.hoisted(() => ({
	put: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: axiosMock }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => path,
}))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({
		api_key: 'test-key',
		content_filter: 'medium',
		search_gifs_enabled: true,
		link_preview_enabled: false,
	}),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: vi.fn(),
	showError: vi.fn(),
}))
vi.mock('@nextcloud/password-confirmation', () => ({
	confirmPassword: vi.fn().mockResolvedValue(undefined),
}))

import { showError, showSuccess } from '@nextcloud/dialogs'
import { confirmPassword } from '@nextcloud/password-confirmation'
import AdminSettings from '../../components/AdminSettings.vue'

function mountAdmin() {
	return mount(AdminSettings, { shallow: true })
}

describe('AdminSettings', () => {
	beforeEach(() => {
		vi.resetAllMocks()
		axiosMock.put.mockResolvedValue({})
		confirmPassword.mockResolvedValue(undefined)
	})

	it('contentFilterOptions returns all 4 levels with id/value/label', () => {
		const wrapper = mountAdmin()
		const opts = wrapper.vm.contentFilterOptions
		expect(opts).toHaveLength(4)
		expect(opts.map((o) => o.value)).toEqual(['off', 'low', 'medium', 'high'])
		opts.forEach((o) => {
			expect(o).toHaveProperty('id')
			expect(o).toHaveProperty('label')
		})
	})

	it('selectedContentFilter returns matching option for the current state', () => {
		const wrapper = mountAdmin()
		// state.content_filter = 'medium' from loadState mock
		expect(wrapper.vm.selectedContentFilter).toEqual({
			id: 'medium',
			value: 'medium',
			label: 'Medium',
		})
	})

	it('selectedContentFilter returns null for unknown value', () => {
		const wrapper = mountAdmin()
		wrapper.vm.state.content_filter = 'xxx'
		expect(wrapper.vm.selectedContentFilter).toBeNull()
	})

	it('saveOptions calls normal endpoint for non-sensitive values', async () => {
		const wrapper = mountAdmin()
		await wrapper.vm.saveOptions({ content_filter: 'high' })
		await flushPromises()

		expect(confirmPassword).not.toHaveBeenCalled()
		expect(axiosMock.put).toHaveBeenCalledWith(
			'/apps/integration_klipy/admin-config',
			{ values: { content_filter: 'high' } },
		)
		expect(showSuccess).toHaveBeenCalled()
	})

	it('saveOptions calls sensitive endpoint with password confirmation for API key', async () => {
		const wrapper = mountAdmin()
		await wrapper.vm.saveOptions({ api_key: 'new-key' }, true)
		await flushPromises()

		expect(confirmPassword).toHaveBeenCalled()
		expect(axiosMock.put).toHaveBeenCalledWith(
			'/apps/integration_klipy/admin-config/sensitive',
			{ values: { api_key: 'new-key' } },
		)
	})

	it('shows error toast when save fails', async () => {
		axiosMock.put.mockRejectedValue(new Error('network'))

		const wrapper = mountAdmin()
		await wrapper.vm.saveOptions({ content_filter: 'low' })
		await flushPromises()

		expect(showError).toHaveBeenCalled()
	})

	it('onCheckboxChanged converts boolean to "1"/"0" string', async () => {
		const wrapper = mountAdmin()
		wrapper.vm.onCheckboxChanged(false, 'search_gifs_enabled')
		await flushPromises()

		expect(axiosMock.put).toHaveBeenCalledWith(
			'/apps/integration_klipy/admin-config',
			{ values: { search_gifs_enabled: '0' } },
		)
	})
})
