<template>
  <div class="student-activity__filter-fields dash-filter-fields">
    <label class="dash-filter-field">
      <span class="dash-filter-field__label">{{ t('dashboard.activity_filter_area') }}</span>
      <select
        class="form-select"
        :value="area"
        :aria-label="t('dashboard.activity_filter_area')"
        @change="onAreaChange"
      >
        <option v-for="option in areaOptions" :key="option.key" :value="option.key">{{ option.label }}</option>
      </select>
    </label>
    <label class="dash-filter-field">
      <span class="dash-filter-field__label">{{ t('dashboard.activity_filter_status') }}</span>
      <select
        class="form-select"
        :value="status"
        :aria-label="t('dashboard.activity_filter_status')"
        @change="onStatusChange"
      >
        <option v-for="option in statusOptions" :key="option.key" :value="option.key">{{ option.label }}</option>
      </select>
    </label>
    <label class="dash-filter-field">
      <span class="dash-filter-field__label">{{ t('dashboard.activity_filter_surah') }}</span>
      <input
        class="form-control"
        type="number"
        min="1"
        max="114"
        inputmode="numeric"
        :value="surah"
        :aria-label="t('dashboard.activity_filter_surah')"
        @change="$emit('surah', $event.target.value)"
      >
    </label>
    <label class="dash-filter-field">
      <span class="dash-filter-field__label">{{ t('dashboard.activity_from') }}</span>
      <input
        class="form-control"
        type="date"
        :value="from"
        :aria-label="t('dashboard.activity_from')"
        @change="$emit('from', $event.target.value)"
      >
    </label>
    <label class="dash-filter-field">
      <span class="dash-filter-field__label">{{ t('dashboard.activity_to') }}</span>
      <input
        class="form-control"
        type="date"
        :value="to"
        :aria-label="t('dashboard.activity_to')"
        @change="$emit('to', $event.target.value)"
      >
    </label>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'StudentActivityFilters',
  mixins: [i18nMixin],
  props: {
    area: { type: String, default: 'all' },
    status: { type: String, default: 'all' },
    from: { type: String, default: '' },
    to: { type: String, default: '' },
    surah: { type: [String, Number], default: '' },
    areaOptions: { type: Array, default: () => [] },
    statusOptions: { type: Array, default: () => [] },
  },
  emits: ['area', 'status', 'from', 'to', 'surah'],
  methods: {
    onAreaChange(event) {
      this.$emit('area', event.target.value || 'all')
    },
    onStatusChange(event) {
      this.$emit('status', event.target.value || 'all')
    },
  },
}
</script>
