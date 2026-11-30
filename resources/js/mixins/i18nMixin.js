import { tp as tpMessage, pluralT } from '../utils/i18nPlural.js'
import { unwrapLocale } from '../utils/i18nFormat.js'

/**
 * Shared i18n helper for Options API components.
 */
export const i18nMixin = {
  computed: {
    formatterLocale() {
      return unwrapLocale(this.$i18n?.global?.locale?.value ?? this.$i18n?.locale)
    },
  },
  methods: {
    t(key, params = {}) {
      const translator = this.$t
      if (typeof translator !== 'function') return key
      return translator(key, params)
    },
    /** ICU plural messages (Intl.PluralRules + locale JSON). */
    tp(key, count, params = {}) {
      if (!this.$i18n) return key
      return tpMessage(this.$i18n, key, count, params)
    },
    /** Same plural rules as `tp`, using locale JSON suffix keys — for formatter modules that only receive `t`. */
    pluralCount(key, count, params = {}) {
      return pluralT(this.t, key, count, params, this.formatterLocale)
    },
  },
  mounted() {
    this._i18nLocaleHandler = (event) => {
      this.$forceUpdate?.()
      if (typeof this.onLocaleChange === 'function') {
        this.onLocaleChange(event?.detail?.locale)
      }
    }
    window.addEventListener('mutqin:locale-change', this._i18nLocaleHandler)
  },
  beforeUnmount() {
    if (this._i18nLocaleHandler) {
      window.removeEventListener('mutqin:locale-change', this._i18nLocaleHandler)
    }
  },
}
