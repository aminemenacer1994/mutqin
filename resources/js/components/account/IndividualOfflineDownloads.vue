<template>
  <div>
    <div class="profile-card-head">
      <h2>{{ t('memorisation.offlineDownload.manageTitle') }}</h2>
      <p>{{ t('memorisation.offlineDownload.manageHint') }}</p>
    </div>
    <p v-if="grace" class="profile-field-hint">{{ grace }}</p>
    <p v-if="!packs.length" class="profile-field-hint">{{ t('memorisation.offlineDownload.empty') }}</p>
    <ul v-else class="profile-download-list">
      <li v-for="pack in packs" :key="pack.id">
        <div>
          <strong>{{ pack.surahName }}</strong>
          <p class="profile-field-hint">{{ pack.reciterName || pack.reciter }} · {{ stateLabel(pack) }} · {{ formatDownloadBytes(pack.bytes) }}</p>
        </div>
        <div class="profile-download-list__actions">
          <button v-if="pack.status === 'downloading'" type="button" class="billing-secondary-btn profile-mini-btn" @click="pause(pack)">{{ t('common.pause') }}</button>
          <button v-else-if="pack.status === 'failed' || pack.status === 'paused' || pack.status === 'evicted'" type="button" class="billing-secondary-btn profile-mini-btn" @click="retry(pack)">{{ t('common.retry') }}</button>
          <button type="button" class="billing-secondary-btn profile-mini-btn" @click="remove(pack)">{{ t('common.delete') }}</button>
        </div>
      </li>
    </ul>
    <OfflineAudioUpgradeModal :open="upgradeOpen" @close="upgradeOpen = false" />
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import OfflineAudioUpgradeModal from '../audio/OfflineAudioUpgradeModal.vue'
import {
  currentDecision,
  deletePack,
  downloadPack,
  formatBytes,
  listPacks,
  pauseDownload,
} from '../../scripts/audio/offlineAudioLibrary.js'

export default {
  name: 'IndividualOfflineDownloads',
  components: { OfflineAudioUpgradeModal },
  mixins: [i18nMixin],
  data() {
    return { packs: [], decision: null, upgradeOpen: false }
  },
  computed: {
    grace() {
      if (!this.decision?.graceUntil || this.decision.download) return ''
      return this.t('memorisation.offlineDownload.grace', { date: String(this.decision.graceUntil).slice(0, 10) })
    },
  },
  mounted() {
    this.reload()
  },
  methods: {
    formatDownloadBytes(bytes) {
      return formatBytes(bytes)
    },
    stateLabel(pack) {
      const key = `memorisation.offlineDownload.state_${pack?.status || 'idle'}`
      const label = this.t(key)
      return label === key ? (pack?.status || '') : label
    },
    async reload() {
      this.decision = await currentDecision().catch(() => null)
      this.packs = await listPacks().catch(() => [])
    },
    pause(pack) {
      pauseDownload(pack.id)
      this.reload()
    },
    async retry(pack) {
      const decision = await currentDecision().catch(() => null)
      if (!decision?.download) {
        this.upgradeOpen = true
        return
      }
      try {
        await downloadPack({
          reciter: pack.reciter,
          surah: pack.surah,
          surahName: pack.surahName,
          reciterName: pack.reciterName,
          onProgress: () => this.reload(),
        })
      } catch (error) {
        if (error?.code === 'plan_required') this.upgradeOpen = true
      }
      await this.reload()
    },
    async remove(pack) {
      await deletePack(pack.id)
      await this.reload()
    },
  },
}
</script>
