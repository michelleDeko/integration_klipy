<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div id="klipy_prefs" class="section">
		<h2>
			<KlipyIcon />
			{{ t('integration_klipy', 'Klipy integration') }}
		</h2>
		<div id="klipy-content">
			<NcTextField
				v-model="state.api_key"
				class="input"
				type="password"
				:label="t('integration_klipy', 'Klipy API key')"
				:showTrailingButton="!!state.api_key"
				@update:modelValue="onInput"
				@trailingButtonClick="state.api_key = '' ; onInput()">
				<template #icon>
					<KeyOutlineIcon :size="20" />
				</template>
			</NcTextField>
			<NcNoteCard v-if="state.api_key === ''"
				type="info">
				<p>
					{{ t('integration_klipy', 'You can create a free Klipy API key in the Klipy Partner Panel.') }}
				</p>
				<a href="https://partner.klipy.com/api-keys" target="_blank" class="external">
					{{ t('integration_klipy', 'Klipy Partner Panel') }}
				</a>
			</NcNoteCard>
			<NcSelect
				:modelValue="selectedContentFilter"
				class="content-filter-select"
				:inputLabel="t('integration_klipy', 'Content filter')"
				label="label"
				:options="contentFilterOptions"
				inputId="klipy-content-filter-select"
				@update:modelValue="onContentFilterChange" />
			<NcFormBox>
				<NcFormBoxSwitch
					:modelValue="state.search_gifs_enabled"
					@update:modelValue="onCheckboxChanged($event, 'search_gifs_enabled')">
					{{ t('integration_klipy', 'Enable search provider for GIFs') }}
				</NcFormBoxSwitch>
				<NcFormBoxSwitch
					:modelValue="state.link_preview_enabled"
					@update:modelValue="onCheckboxChanged($event, 'link_preview_enabled')">
					{{ t('integration_klipy', 'Enable Klipy link previews') }}
				</NcFormBoxSwitch>
			</NcFormBox>
		</div>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateUrl } from '@nextcloud/router'
import NcFormBox from '@nextcloud/vue/components/NcFormBox'
import NcFormBoxSwitch from '@nextcloud/vue/components/NcFormBoxSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import KeyOutlineIcon from 'vue-material-design-icons/KeyOutline.vue'
import KlipyIcon from './icons/KlipyIcon.vue'
import { delay } from '../utils.js'

// Klipy content safety filter levels
const contentFilters = {
	off: {
		value: 'off',
		label: t('integration_klipy', 'Off - no filtering'),
	},
	low: {
		value: 'low',
		label: t('integration_klipy', 'Low'),
	},
	medium: {
		value: 'medium',
		label: t('integration_klipy', 'Medium'),
	},
	high: {
		value: 'high',
		label: t('integration_klipy', 'High - strictest'),
	},
}

export default {
	name: 'AdminSettings',

	components: {
		KlipyIcon,
		NcFormBox,
		NcFormBoxSwitch,
		NcSelect,
		NcNoteCard,
		NcTextField,
		KeyOutlineIcon,
	},

	props: [],

	data() {
		return {
			state: loadState('integration_klipy', 'admin-config'),
			// to prevent some browsers to fill fields with remembered passwords
			readonly: true,
		}
	},

	computed: {
		contentFilterOptions() {
			return Object.values(contentFilters).map((cf) => {
				return {
					id: cf.value,
					value: cf.value,
					label: cf.label,
				}
			})
		},

		selectedContentFilter() {
			if (contentFilters[this.state.content_filter]) {
				const cf = contentFilters[this.state.content_filter]
				return {
					id: cf.value,
					value: cf.value,
					label: cf.label,
				}
			}
			return null
		},
	},

	watch: {
	},

	mounted() {
	},

	methods: {
		onCheckboxChanged(newValue, key) {
			this.state[key] = newValue
			this.saveOptions({ [key]: this.state[key] ? '1' : '0' })
		},

		onContentFilterChange(newContentFilter) {
			this.state.content_filter = newContentFilter.value
			this.saveOptions({ content_filter: this.state.content_filter })
		},

		onInput() {
			delay(() => {
				this.saveOptions({
					api_key: this.state.api_key,
				}, true)
			}, 2000)()
		},

		async saveOptions(values, sensitive = false) {
			if (sensitive) {
				await confirmPassword()
			}

			const req = {
				values,
			}
			const url = sensitive
				? generateUrl('/apps/integration_klipy/admin-config/sensitive')
				: generateUrl('/apps/integration_klipy/admin-config')
			axios.put(url, req)
				.then(() => {
					showSuccess(t('integration_klipy', 'Klipy admin options saved'))
				})
				.catch((error) => {
					showError(t('integration_klipy', 'Failed to save Klipy admin options'))
					console.error(error)
				})
		},
	},
}
</script>

<style scoped lang="scss">
#klipy_prefs {
	#klipy-content {
		margin-left: 40px;
		display: flex;
		flex-direction: column;
		max-width: 800px;
		gap: 8px;
	}

	h2 {
		display: flex;
		gap: 8px;
		align-items: center;
		justify-content: start;
	}

	.content-filter-select {
		min-width: 350px;
		margin: 0 !important;
	}
}
</style>
