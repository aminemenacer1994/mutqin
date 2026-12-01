<template>
  <div
    class="widget-preview"
    :class="[`is-${size}`, { 'is-compact': compact, 'is-empty': model.empty }]"
    :aria-label="title"
  >
    <header class="widget-preview__bar">
      <i class="bi" :class="icon" aria-hidden="true"></i>
      <span>{{ title }}</span>
    </header>
    <p class="widget-preview__headline">{{ model.headline || emptyLabel }}</p>
    <ul v-if="visibleStats.length" class="widget-preview__stats">
      <li v-for="stat in visibleStats" :key="stat.label">
        <strong>{{ stat.value }}</strong>
        <span>{{ stat.label }}</span>
      </li>
    </ul>
    <ul v-if="visibleRows.length" class="widget-preview__rows">
      <li v-for="row in visibleRows" :key="row">{{ row }}</li>
    </ul>
    <p v-if="stale" class="widget-preview__stale">{{ staleLabel }}</p>
  </div>
</template>

<script>
export default {
  name: 'WidgetPreview',
  props: {
    title: { type: String, default: '' },
    icon: { type: String, default: 'bi-grid' },
    size: { type: String, default: 'medium' },
    compact: { type: Boolean, default: false },
    stale: { type: Boolean, default: false },
    staleLabel: { type: String, default: '' },
    emptyLabel: { type: String, default: '' },
    model: {
      type: Object,
      default: () => ({ empty: true, headline: '', stats: [], rows: [] }),
    },
  },
  computed: {
    visibleStats() {
      if (this.model?.empty) return []
      const stats = Array.isArray(this.model?.stats) ? this.model.stats : []
      if (this.compact || this.size === 'small') return stats.slice(0, 1)
      return stats.slice(0, 3)
    },
    visibleRows() {
      if (this.model?.empty || this.compact || this.size === 'small') return []
      const rows = Array.isArray(this.model?.rows) ? this.model.rows : []
      return this.size === 'large' ? rows.slice(0, 3) : rows.slice(0, 2)
    },
  },
}
</script>

<style scoped>
.widget-preview {
  display: grid;
  align-content: start;
  gap: 8px;
  width: 100%;
  min-width: 0;
  padding: 12px;
  border: 1px solid var(--teacher-line, var(--border));
  border-radius: var(--teacher-radius, 14px);
  background:
    linear-gradient(180deg, color-mix(in srgb, var(--teacher-accent, var(--accent)) 16%, var(--teacher-surface, var(--surface-strong))) 0%, var(--teacher-surface, var(--surface-strong)) 48%);
  color: var(--teacher-text, var(--text));
  box-shadow: var(--teacher-shadow, none);
}
.widget-preview.is-small,
.widget-preview.is-compact {
  max-width: 168px;
  min-height: 108px;
  padding: 10px;
}
.widget-preview.is-medium {
  max-width: 320px;
  min-height: 148px;
}
.widget-preview.is-large {
  max-width: 420px;
  min-height: 188px;
  padding: 16px;
}
.widget-preview.is-compact {
  width: 132px;
  max-width: 132px;
  min-height: 112px;
  gap: 6px;
}
.widget-preview__bar {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  color: var(--teacher-accent-ink, var(--accent-strong));
  font-size: 11px;
  font-weight: 650;
}
.widget-preview__bar span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.widget-preview.is-compact .widget-preview__bar span {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
.widget-preview__headline {
  margin: 0;
  font-size: 15px;
  font-weight: 650;
  line-height: 1.25;
  letter-spacing: -0.01em;
}
.widget-preview.is-compact .widget-preview__headline,
.widget-preview.is-small .widget-preview__headline {
  font-size: 13px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.widget-preview__stats,
.widget-preview__rows {
  list-style: none;
  margin: 0;
  padding: 0;
}
.widget-preview__stats {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
}
.widget-preview__stats li {
  display: grid;
  gap: 1px;
  min-width: 0;
}
.widget-preview__stats strong {
  font-size: 16px;
  font-weight: 650;
  line-height: 1.1;
}
.widget-preview__stats span,
.widget-preview__rows,
.widget-preview__stale {
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 12px;
  line-height: 1.3;
}
.widget-preview__rows {
  display: grid;
  gap: 3px;
}
.widget-preview__rows li {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.widget-preview__stale {
  margin: 0;
}
html[data-theme="dark"] .widget-preview {
  background:
    linear-gradient(180deg, color-mix(in srgb, var(--teacher-accent, var(--accent)) 22%, var(--teacher-surface, var(--surface-2))) 0%, var(--teacher-surface, var(--surface-2)) 52%);
}
</style>
