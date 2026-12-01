<template>
  <section class="widgets-settings" :aria-labelledby="headingId">
  <header class="teacher-account__section-head">
      <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-grid-3x3-gap"></i></span>
      <div>
        <h2 :id="headingId">{{ t('widgets.settings.title') }}</h2>
        <p>{{ t('widgets.settings.lede') }}</p>
      </div>
    </header>

    <p v-if="loadError" class="teacher-account__error" role="alert">{{ loadError }}</p>
    <div v-else-if="loading" class="learner-home__skeleton" role="status"><span></span><span></span></div>

    <template v-else>
      <p class="widgets-settings__disclaimer" role="note">{{ t('widgets.settings.native_only_disclaimer') }}</p>
      <p class="widgets-settings__disclaimer widgets-settings__disclaimer--muted">{{ t('widgets.settings.shortcut_not_widget') }}</p>

      <div v-if="roles.length > 1" class="widgets-settings__role">
        <label :for="roleSelectId">{{ t('widgets.settings.active_role') }}</label>
        <select :id="roleSelectId" v-model="prefs.active_role" class="form-select form-select-sm" @change="savePrefs">
          <option v-for="role in roles" :key="role" :value="role">{{ t(`widgets.roles.${role}`, role) }}</option>
        </select>
      </div>

      <fieldset class="widgets-settings__privacy">
        <legend>{{ t('widgets.settings.privacy_title') }}</legend>
        <label class="widgets-settings__toggle">
          <input v-model="prefs.offline_cache_enabled" type="checkbox" @change="savePrefs">
          <span>{{ t('widgets.settings.offline_cache') }}</span>
        </label>
        <label class="widgets-settings__toggle">
          <input v-model="prefs.show_stale_indicators" type="checkbox" @change="savePrefs">
          <span>{{ t('widgets.settings.stale_indicators') }}</span>
        </label>
        <label v-if="showTeacherPrivacy" class="widgets-settings__toggle">
          <input v-model="prefs.show_student_names_on_teacher_device" type="checkbox" @change="savePrefs">
          <span>{{ t('widgets.settings.teacher_names') }}</span>
        </label>
      </fieldset>

      <div class="widgets-settings__guides">
        <h3>{{ t('widgets.settings.install_title') }}</h3>
        <details v-for="guide in platformGuides" :key="guide.platform" class="widgets-settings__guide">
          <summary>{{ t(guide.title_key) }}</summary>
          <ol class="widgets-settings__steps">
            <li v-for="(step, index) in stepsFor(guide.steps_key)" :key="`${guide.platform}-${index}`">{{ step }}</li>
          </ol>
          <p v-if="guide.requires_host_app" class="widgets-settings__host-note">{{ t('widgets.settings.host_app_required') }}</p>
        </details>
      </div>

      <ul class="widgets-settings__catalog" role="list">
        <li v-for="entry in catalogEntries" :key="entry.key" class="widgets-settings__card card">
          <div class="widgets-settings__card-head">
            <h4>{{ t(entry.title_key) }}</h4>
            <span class="profile-inline-badge">{{ t(`widgets.privacy.${entry.privacy}`, entry.privacy) }}</span>
          </div>
          <p class="widgets-settings__card-desc">{{ t(entry.description_key) }}</p>
          <p v-if="previewStale(entry.key)" class="widgets-settings__stale" role="status">{{ t('widgets.settings.preview_stale') }}</p>
          <pre v-if="previewSnippet(entry.key)" class="widgets-settings__preview" :aria-label="t('widgets.settings.preview_label')">{{ previewSnippet(entry.key) }}</pre>
        </li>
      </ul>

      <section class="widgets-settings__devices" aria-labelledby="widgets-devices-heading">
        <h3 id="widgets-devices-heading">{{ t('widgets.settings.devices_title') }}</h3>
        <p>{{ t('widgets.settings.devices_hint') }}</p>
        <ul v-if="devices.length" role="list" class="widgets-settings__device-list">
          <li v-for="device in devices" :key="device.device_uuid" class="widgets-settings__device">
            <span>{{ deviceLabel(device) }}</span>
            <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="revoking === device.device_uuid" @click="revoke(device.device_uuid)">
              {{ revoking === device.device_uuid ? t('widgets.settings.revoking') : t('widgets.settings.revoke') }}
            </button>
          </li>
        </ul>
        <p v-else class="teacher-account__empty">{{ t('widgets.settings.devices_empty') }}</p>
      </section>
    </template>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { widgetsApi } from '../../scripts/api/widgets'

export default {
  name: 'WidgetsShortcutsSettings',
  mixins: [i18nMixin],
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      loading: true,
      loadError: '',
      saving: false,
      revoking: '',
      headingId: `widgets-settings-${uid}`,
      roleSelectId: `widgets-role-${uid}`,
      catalogEntries: [],
      platformGuides: [],
      roles: [],
      devices: [],
      prefs: {
        offline_cache_enabled: true,
        show_stale_indicators: true,
        show_student_names_on_teacher_device: true,
        preferred_learning_group_id: null,
        active_role: null,
      },
      preview: null,
      previewLoadedAt: 0,
    }
  },
  computed: {
    showTeacherPrivacy() {
      return this.roles.includes('teacher')
    },
  },
  mounted() {
    this.bootstrap()
  },
  methods: {
    async bootstrap() {
      this.loading = true
      this.loadError = ''
      try {
        const [catalog, prefs, devices, preview] = await Promise.all([
          widgetsApi.catalog(),
          widgetsApi.preferences(),
          widgetsApi.listDevices().catch(() => []),
          widgetsApi.preview().catch(() => null),
        ])
        this.catalogEntries = Array.isArray(catalog?.widgets) ? catalog.widgets : []
        this.platformGuides = Array.isArray(catalog?.platform_guides) ? catalog.platform_guides : []
        this.roles = Array.isArray(catalog?.roles) ? catalog.roles : []
        this.prefs = { ...this.prefs, ...(prefs || {}) }
        this.devices = devices
        this.preview = preview
        this.previewLoadedAt = Date.now()
      } catch (error) {
        if (error?.response?.status === 404) {
          this.loadError = this.t('widgets.settings.unavailable')
        } else {
          this.loadError = error?.response?.data?.message || this.t('widgets.settings.load_failed')
        }
      } finally {
        this.loading = false
      }
    },
    stepsFor(key) {
      const raw = this.t(key)
      return Array.isArray(raw) ? raw : (typeof raw === 'string' ? raw.split('\n').filter(Boolean) : [])
    },
    previewSnippet(key) {
      const block = this.preview?.widgets?.[key]
      if (!block || typeof block !== 'object') return ''
      try {
        return JSON.stringify(block, null, 2).split('\n').slice(0, 8).join('\n')
      } catch {
        return ''
      }
    },
    previewStale(key) {
      if (!this.prefs.show_stale_indicators || !this.preview?.client_hints?.stale_after) return false
      if (!this.previewSnippet(key)) return false
      const staleAfter = Date.parse(this.preview.client_hints.stale_after)
      return Number.isFinite(staleAfter) && Date.now() > staleAfter
    },
    deviceLabel(device) {
      const platform = device?.platform ? this.t(`widgets.platforms.${device.platform}`, device.platform) : ''
      const label = device?.label || platform
      return label || device?.device_uuid
    },
    async savePrefs() {
      if (this.saving) return
      this.saving = true
      try {
        const updated = await widgetsApi.updatePreferences({ ...this.prefs })
        this.prefs = { ...this.prefs, ...updated }
        this.preview = await widgetsApi.preview()
        this.previewLoadedAt = Date.now()
      } catch (error) {
        this.loadError = error?.response?.data?.message || this.t('widgets.settings.save_failed')
      } finally {
        this.saving = false
      }
    },
    async revoke(deviceUuid) {
      if (!deviceUuid || this.revoking) return
      this.revoking = deviceUuid
      try {
        await widgetsApi.revokeDevice(deviceUuid)
        this.devices = await widgetsApi.listDevices()
      } catch (error) {
        this.loadError = error?.response?.data?.message || this.t('widgets.settings.revoke_failed')
      } finally {
        this.revoking = ''
      }
    },
  },
}
</script>

<style scoped>
.widgets-settings__disclaimer {
  margin: 0 0 0.75rem;
  font-size: 0.88rem;
  line-height: 1.45;
}
.widgets-settings__disclaimer--muted {
  color: var(--muted, #5c574f);
  margin-bottom: 1rem;
}
.widgets-settings__role {
  display: grid;
  gap: 0.35rem;
  max-width: 16rem;
  margin-bottom: 1rem;
}
.widgets-settings__privacy {
  border: 0;
  margin: 0 0 1.25rem;
  padding: 0;
  display: grid;
  gap: 0.55rem;
}
.widgets-settings__toggle {
  display: flex;
  gap: 0.55rem;
  align-items: flex-start;
  font-size: 0.9rem;
}
.widgets-settings__guides {
  margin-bottom: 1.25rem;
}
.widgets-settings__guide {
  margin-top: 0.45rem;
  border: 1px solid color-mix(in srgb, var(--border, #d8d2c8) 75%, transparent);
  border-radius: 0.75rem;
  padding: 0.55rem 0.75rem;
}
.widgets-settings__steps {
  margin: 0.5rem 0 0;
  padding-inline-start: 1.15rem;
  font-size: 0.86rem;
}
.widgets-settings__host-note {
  margin: 0.5rem 0 0;
  font-size: 0.82rem;
  color: var(--muted, #5c574f);
}
.widgets-settings__catalog {
  list-style: none;
  margin: 0 0 1.25rem;
  padding: 0;
  display: grid;
  gap: 0.75rem;
}
.widgets-settings__card {
  padding: 0.85rem 0.95rem;
}
.widgets-settings__card-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem;
  justify-content: space-between;
}
.widgets-settings__card-desc {
  margin: 0.35rem 0 0;
  font-size: 0.86rem;
  color: var(--muted, #5c574f);
}
.widgets-settings__preview {
  margin: 0.55rem 0 0;
  font-size: 0.72rem;
  max-height: 8rem;
  overflow: auto;
  border-radius: 0.5rem;
  padding: 0.45rem 0.55rem;
  background: color-mix(in srgb, var(--surface, #fff) 92%, var(--border, #d8d2c8));
}
.widgets-settings__stale {
  margin: 0.45rem 0 0;
  font-size: 0.8rem;
  color: var(--warning, #9a6700);
}
.widgets-settings__device-list {
  list-style: none;
  margin: 0.5rem 0 0;
  padding: 0;
  display: grid;
  gap: 0.45rem;
}
.widgets-settings__device {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  font-size: 0.88rem;
}
</style>