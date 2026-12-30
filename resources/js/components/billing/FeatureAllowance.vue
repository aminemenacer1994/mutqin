<template>
  <div
    v-if="usage"
    class="feature-allowance"
    :class="stateClass"
    :data-theme="theme || null"
    role="status"
  >
    <span v-if="pending" class="feature-allowance__label">{{ t('toasts.billingAllowance.loadingSessions') }}</span>
    <template v-else>
      <span v-if="stateLabel" class="feature-allowance__state">{{ stateLabel }}</span>
      <span v-if="showCount" class="feature-allowance__label">{{ countLabel }}</span>
      <span v-if="showReset" class="feature-allowance__reset">{{ resetLabel }}</span>
      <button
        v-if="blocked && manage"
        type="button"
        class="feature-allowance__action"
        @click="$emit('manage')"
      >{{ manageLabel }}</button>
      <button
        v-if="blocked && upgrade && promptsVisible"
        type="button"
        class="feature-allowance__action"
        @click="$emit('upgrade')"
      >{{ upgradeLabel }}</button>
    </template>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'FeatureAllowance',
  mixins: [i18nMixin],
  props: {
    usage: { type: Object, default: null },
    theme: { type: String, default: '' },
    unlimitedLabel: { type: String, default: '' },
    upgradeLabel: { type: String, default: 'Upgrade' },
    manageLabel: { type: String, default: 'Manage' },
    upgrade: { type: Boolean, default: false },
    manage: { type: Boolean, default: false },
    floating: { type: Boolean, default: false },
    countStyle: { type: String, default: '' },
  },
  emits: ['upgrade', 'manage'],
  computed: {
    promptsVisible() {
      if (typeof window === 'undefined') return true
      return window.mutqinEntitlements?.upgrade_prompt !== false
        && window.mutqinEntitlements?.override !== 'super_admin'
    },
    pending() {
      if (this.usage?.loading === true) return true
      if (this.usage?.unlimited === true) return false
      return this.usage?.used == null && this.usage?.limit == null && this.usage?.remaining == null
    },
    unlimited() {
      return !this.pending && this.usage?.unlimited === true
    },
    warning() {
      const remaining = Number(this.usage?.remaining)
      const limit = Number(this.usage?.limit)
      if (!Number.isFinite(remaining) || !Number.isFinite(limit) || limit < 1) return false
      return remaining > 0 && remaining <= Math.max(1, Math.ceil(limit * 0.2))
    },
    blocked() {
      return !this.pending && !this.unlimited && this.usage?.allowed === false
    },
    stateClass() {
      return {
        'is-unlimited': this.unlimited,
        'is-blocked': this.blocked,
        'is-warning': this.warning && !this.blocked,
        'is-normal': !this.unlimited && !this.blocked && !this.warning,
        'is-floating': this.floating,
      }
    },
    stateLabel() {
      if (this.pending) return ''
      if (this.countStyle === 'tries' || this.countStyle === 'saves' || this.countStyle === 'capacity') return ''
      if (this.unlimited) return ''
      if (this.blocked) return this.t('toasts.billingAllowance.stateReached')
      if (this.warning) return this.t('toasts.billingAllowance.stateApproaching')
      return this.t('toasts.billingAllowance.stateRemaining')
    },
    showCount() {
      if (this.pending) return false
      if (this.unlimited) return true
      return this.countLabel !== ''
    },
    countLabel() {
      if (this.unlimited) return this.unlimitedLabel || this.t('toasts.billingAllowance.stateUnlimited')
      const remaining = Number(this.usage?.remaining)
      const limit = Number(this.usage?.limit)
      if (!Number.isFinite(remaining) || !Number.isFinite(limit)) return ''
      if (this.countStyle === 'tries') {
        const key = remaining === 1 ? 'toasts.billingAllowance.triesLeftOne' : 'toasts.billingAllowance.triesLeft'
        return this.t(key, { remaining, limit })
      }
      if (this.countStyle === 'saves') {
        return this.t('toasts.billingAllowance.savesLeft', { remaining, limit })
      }
      if (this.countStyle === 'capacity') {
        return this.t('toasts.billingAllowance.sessionCapacity', { used: Math.max(0, limit - remaining), max: limit })
      }
      return `${remaining} / ${limit}`
    },
    showReset() {
      return !this.pending && (this.warning || this.blocked) && !!this.usage?.resets_at && this.countStyle !== 'saves' && this.countStyle !== 'capacity'
    },
    resetLabel() {
      const when = new Date(this.usage?.resets_at)
      if (Number.isNaN(when.getTime())) return ''
      return this.t('toasts.billingAllowance.resetsAt', { when: when.toLocaleString() })
    },
  },
}
</script>

<style scoped>
.feature-allowance {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem 0.55rem;
  max-width: 100%;
  color: inherit;
  font-size: 0.75rem;
  line-height: 1.3;
}
.feature-allowance__state {
  font-weight: 700;
}
.feature-allowance__label {
  font-variant-numeric: tabular-nums;
}
.feature-allowance.is-warning {
  color: #7a4e12;
}
.feature-allowance.is-blocked {
  color: #8d2f2f;
}
.feature-allowance.is-unlimited,
.feature-allowance.is-normal {
  opacity: 0.92;
}
.feature-allowance__reset {
  opacity: 0.85;
}
.feature-allowance__action {
  border: 0;
  padding: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  font-weight: 700;
  text-decoration: underline;
  cursor: pointer;
}
.feature-allowance__action:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}
[data-theme="dark"] .feature-allowance.is-warning {
  color: #e6c27a;
}
[data-theme="dark"] .feature-allowance.is-blocked {
  color: #f0b4b4;
}
</style>
