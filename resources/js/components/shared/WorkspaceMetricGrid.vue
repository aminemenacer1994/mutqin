<template>
  <div class="workspace-metric-grid" role="list">
    <article
      v-for="card in cards"
      :key="card.key"
      class="teacher-metric workspace-metric-grid__card"
      role="listitem"
      :aria-describedby="card.hint ? `${cardHintId(card)}` : undefined"
    >
      <span v-if="card.icon" class="teacher-metric__icon" aria-hidden="true">
        <i class="bi" :class="card.icon"></i>
      </span>
      <div class="teacher-metric__copy">
        <strong class="teacher-metric__value dash-num">{{ card.value }}</strong>
        <span class="workspace-metric-grid__label-row">
          <span class="teacher-metric__label">{{ card.label }}</span>
          <AccessibleInfoTip
            v-if="card.infoTip"
            :text="card.infoTip"
            :label="card.infoLabel || card.label"
            root-class="workspace-metric-grid__tip"
          />
        </span>
        <span v-if="card.badge" class="teacher-badge" :class="card.badge.key === 'teacher' ? 'teacher-badge--good' : ''">{{ card.badge.label }}</span>
        <p v-if="card.hint" :id="cardHintId(card)" class="teacher-meta workspace-metric-grid__hint">{{ card.hint }}</p>
        <p v-if="card.delta" class="teacher-meta">{{ card.delta }}</p>
      </div>
    </article>
  </div>
</template>

<script>
import AccessibleInfoTip from './AccessibleInfoTip.vue'

// Read-only metrics use the teacher surface and typography without disabled buttons.
export default {
  name: 'WorkspaceMetricGrid',
  components: { AccessibleInfoTip },
  props: { cards: { type: Array, default: () => [] } },
  methods: {
    cardHintId(card) {
      return `workspace-metric-hint-${String(card?.key || 'metric')}`
    },
  },
}
</script>

<style scoped>
.workspace-metric-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
  gap: var(--space-3);
  min-width: 0;
}
.workspace-metric-grid__card { align-items: start; height: 100%; }
.workspace-metric-grid__card .teacher-metric__copy { display: grid; gap: var(--space-1); min-width: 0; }
.workspace-metric-grid__card .teacher-metric__value { overflow-wrap: normal; }
.workspace-metric-grid__hint { margin: 0; }
.workspace-metric-grid__card .teacher-badge { justify-self: start; margin-block: var(--space-1); }
.workspace-metric-grid__label-row {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  min-width: 0;
  flex-wrap: wrap;
}
.workspace-metric-grid__label-row :deep(.mutqin-info-tip) {
  width: 24px;
  height: 24px;
  margin: -4px 0;
}
</style>