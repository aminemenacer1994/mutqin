<template>
  <section class="mutqin-avatar-editor" :class="{ 'student-avatar-editor': compactActions }" :aria-labelledby="headingId">
    <div class="mutqin-avatar-editor__hero">
      <ProfileAvatar
        :name="displayName"
        :avatar-url="state.avatar_url"
        :initials="state.initials"
        size="lg"
      />
      <div class="mutqin-avatar-editor__hero-copy">
        <h3 :id="headingId">{{ t('profile.avatar_title') }}</h3>
        <p>{{ t('profile.avatar_hint') }}</p>
        <div class="mutqin-avatar-editor__actions">
          <label class="btn btn-primary btn-sm mutqin-avatar-editor__upload" :title="t('profile.avatar_upload')">
            <input
              ref="fileInput"
              type="file"
              class="visually-hidden"
              accept="image/jpeg,image/png,image/webp"
              :disabled="busy"
              :aria-label="t('profile.avatar_upload')"
              @change="onFileChange"
            >
            <i class="bi bi-camera" aria-hidden="true"></i>
            <span :class="{ 'student-action__label': compactActions }">{{ t('profile.avatar_upload') }}</span>
          </label>
          <button type="button" class="btn btn-outline-secondary btn-sm mutqin-avatar-editor__remove" :disabled="busy || !canRemove" :aria-label="t('profile.avatar_remove')" @click="removeAvatar">
            <i class="bi bi-trash3 mutqin-avatar-editor__remove-icon" aria-hidden="true"></i>
            <span :class="{ 'student-action__label': compactActions }">{{ t('profile.avatar_remove') }}</span>
          </button>
        </div>
      </div>
    </div>

    <p v-if="error" class="mutqin-avatar-editor__error" role="alert">{{ error }}</p>
    <p v-if="success" class="mutqin-avatar-editor__success" role="status">{{ success }}</p>

    <div v-if="presets.length" class="mutqin-avatar-editor__presets-wrap">
      <p class="mutqin-avatar-editor__presets-label">{{ t('profile.avatar_presets') }}</p>
      <div class="mutqin-avatar-editor__presets" role="group" :aria-label="t('profile.avatar_presets')">
        <button
          v-for="preset in presets"
          :key="preset.key"
          type="button"
          class="mutqin-avatar-editor__preset"
          :class="{ 'is-selected': state.avatar_preset_key === preset.key }"
          :disabled="busy"
          :aria-pressed="state.avatar_preset_key === preset.key ? 'true' : 'false'"
          :title="t(preset.label_key)"
          :aria-label="t(preset.label_key)"
          @click="selectPreset(preset.key)"
        >
          <img :src="preset.url" alt="">
        </button>
      </div>
    </div>

    <Teleport to="body">
    <div
      v-if="cropPreviewUrl"
      class="mutqin-avatar-crop-modal" :class="{ 'student-avatar-editor': compactActions }"
      role="dialog"
      aria-modal="true"
      :aria-label="t('profile.avatar_crop_region')"
      @keydown.esc.prevent="cancelCrop"
    >
      <div class="mutqin-avatar-crop-modal__backdrop" aria-hidden="true" @click="cancelCrop"></div>
      <div class="mutqin-avatar-crop-modal__panel" ref="cropDialog" tabindex="-1">
        <header class="mutqin-avatar-crop-modal__head">
          <h4>{{ t('profile.avatar_crop_title') }}</h4>
          <p>{{ t('profile.avatar_crop_hint') }}</p>
        </header>

        <div class="mutqin-avatar-crop-modal__body">
          <div
            class="mutqin-avatar-editor__crop-stage"
            ref="cropStage"
            @wheel.prevent="onCropWheel"
          >
            <img ref="cropImage" :src="cropPreviewUrl" alt="" @load="onCropImageLoad">
            <div
              class="mutqin-avatar-editor__crop-window"
              :class="{ 'is-dragging': dragging }"
              :style="cropWindowStyle"
              @pointerdown.prevent="startCropDrag"
            ></div>
          </div>

          <div class="mutqin-avatar-crop-modal__aside">
            <p class="mutqin-avatar-crop-modal__preview-label">{{ t('profile.avatar_preview') }}</p>
            <div class="mutqin-avatar-crop-modal__preview" aria-hidden="true">
              <canvas ref="previewCanvas" width="96" height="96"></canvas>
            </div>

            <label class="mutqin-avatar-crop-modal__zoom" :for="zoomId">
              <span class="mutqin-avatar-crop-modal__zoom-label">
                <i class="bi bi-zoom-out" aria-hidden="true"></i>
                {{ t('profile.avatar_zoom') }}
                <i class="bi bi-zoom-in" aria-hidden="true"></i>
              </span>
              <input
                :id="zoomId"
                v-model.number="cropSize"
                class="mutqin-avatar-crop-modal__range"
                type="range"
                min="0.35"
                max="1"
                step="0.005"
                @input="schedulePreview"
              >
            </label>
          </div>
        </div>

        <footer class="mutqin-avatar-crop-modal__footer">
          <button type="button" class="btn btn-outline-secondary" :class="{ 'student-action': compactActions }" :aria-label="t('profile.avatar_cancel_crop')" :title="t('profile.avatar_cancel_crop')" :disabled="busy" @click="cancelCrop">
            <i v-if="compactActions" class="bi bi-x-lg" aria-hidden="true"></i>
            <span :class="{ 'student-action__label': compactActions }">{{ t('profile.avatar_cancel_crop') }}</span>
          </button>
          <button type="button" class="btn btn-primary mutqin-avatar-crop-modal__save" :class="{ 'student-action': compactActions }" :aria-label="t('profile.avatar_save_crop')" :title="t('profile.avatar_save_crop')" :disabled="busy" @click="confirmCrop">
            <i v-if="!busy" class="bi bi-check2-circle" aria-hidden="true"></i>
            <span :class="{ 'student-action__label': compactActions }">{{ busy ? t('profile.avatar_saving') : t('profile.avatar_save_crop') }}</span>
          </button>
        </footer>
      </div>
    </div>
    </Teleport>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import ProfileAvatar from './ProfileAvatar.vue'
import {
  avatarInitialsFromName,
  bustAvatarUrl,
  fetchProfileAvatarState,
  removeProfileAvatar,
  setProfileAvatarPreset,
  syncGlobalUserAvatars,
  uploadProfileAvatar,
  profileAvatarErrorMessage,
} from '../../scripts/api/profileAvatar'

export default {
  name: 'ProfileAvatarEditor',
  components: { ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    compactActions: { type: Boolean, default: false },
    displayName: { type: String, default: '' },
    managedUserId: { type: Number, default: null },
    headingId: { type: String, default: 'profile-avatar-heading' },
  },
  emits: ['updated'],
  data() {
    return {
      state: { initials: '?', avatar_url: null, avatar_preset_key: null, kind: 'initials' },
      presets: [],
      busy: false,
      error: '',
      success: '',
      cropPreviewUrl: '',
      cropFile: null,
      cropX: 0.5,
      cropY: 0.5,
      cropSize: 0.82,
      stageW: 0,
      stageH: 0,
      dragging: false,
      dragPointerId: null,
      previewFrame: null,
      cropImageNatural: { w: 0, h: 0 },
    }
  },
  computed: {
    zoomId() {
      return `${this.headingId}-zoom`
    },
    canRemove() {
      return Boolean(this.state.avatar_url)
    },
    cropWindowStyle() {
      const size = Math.round(Math.min(this.stageW, this.stageH) * this.cropSize)
      const maxX = Math.max(0, this.stageW - size)
      const maxY = Math.max(0, this.stageH - size)
      const left = Math.round(maxX * this.cropX)
      const top = Math.round(maxY * this.cropY)
      return {
        width: `${size}px`,
        height: `${size}px`,
        transform: `translate3d(${left}px, ${top}px, 0)`,
      }
    },
  },
  watch: {
    cropSize() {
      this.schedulePreview()
    },
    cropPreviewUrl(value) {
      if (value) {
        document.body.classList.add('mutqin-avatar-crop-open')
        this.$nextTick(() => this.$refs.cropDialog?.focus())
      } else {
        document.body.classList.remove('mutqin-avatar-crop-open')
      }
    },
  },
  async mounted() {
    this.state.initials = avatarInitialsFromName(this.displayName)
    await this.refresh()
    window.addEventListener('pointerup', this.endCropDrag)
    window.addEventListener('pointermove', this.onCropDrag)
    window.addEventListener('pointercancel', this.endCropDrag)
  },
  beforeUnmount() {
    window.removeEventListener('pointerup', this.endCropDrag)
    window.removeEventListener('pointermove', this.onCropDrag)
    window.removeEventListener('pointercancel', this.endCropDrag)
    document.body.classList.remove('mutqin-avatar-crop-open')
    this.revokeCropUrl()
    if (this.previewFrame) cancelAnimationFrame(this.previewFrame)
  },
  methods: {
    async refresh() {
      this.error = ''
      try {
        const data = await fetchProfileAvatarState(this.managedUserId)
        this.state = data.avatar || this.state
        this.presets = Array.isArray(data.presets) ? data.presets : []
      } catch (e) {
        this.error = this.t('profile.avatar_load_failed')
      }
    },
    onFileChange(event) {
      const file = event.target.files?.[0]
      event.target.value = ''
      if (!file) return
      if (file.size > 2 * 1024 * 1024) {
        this.error = this.t('profile.avatar_too_large')
        return
      }
      this.error = ''
      this.success = ''
      this.cropFile = file
      this.revokeCropUrl()
      this.cropPreviewUrl = URL.createObjectURL(file)
      this.cropX = 0.5
      this.cropY = 0.5
      this.cropSize = 0.82
    },
    onCropImageLoad() {
      const stage = this.$refs.cropStage
      const img = this.$refs.cropImage
      if (!stage || !img) return
      this.stageW = stage.clientWidth
      this.stageH = stage.clientHeight
      this.cropImageNatural = { w: img.naturalWidth, h: img.naturalHeight }
      this.schedulePreview()
    },
    onCropWheel(event) {
      const delta = event.deltaY > 0 ? -0.025 : 0.025
      this.cropSize = Math.min(1, Math.max(0.35, this.cropSize + delta))
    },
    cancelCrop() {
      this.revokeCropUrl()
      this.cropFile = null
    },
    revokeCropUrl() {
      if (this.cropPreviewUrl) URL.revokeObjectURL(this.cropPreviewUrl)
      this.cropPreviewUrl = ''
    },
    schedulePreview() {
      if (this.previewFrame) cancelAnimationFrame(this.previewFrame)
      this.previewFrame = requestAnimationFrame(() => this.drawPreview())
    },
    drawPreview() {
      const canvas = this.$refs.previewCanvas
      const img = this.$refs.cropImage
      if (!canvas || !img || !this.stageW) return
      const ctx = canvas.getContext('2d')
      if (!ctx) return
      const size = Math.min(this.stageW, this.stageH) * this.cropSize
      const maxX = Math.max(0, this.stageW - size)
      const maxY = Math.max(0, this.stageH - size)
      const left = maxX * this.cropX
      const top = maxY * this.cropY
      const stageRect = this.$refs.cropStage?.getBoundingClientRect()
      const imgRect = img.getBoundingClientRect()
      if (!stageRect || !imgRect.width) return
      const scaleX = img.naturalWidth / imgRect.width
      const scaleY = img.naturalHeight / imgRect.height
      const sx = (left + (imgRect.left - stageRect.left)) * scaleX
      const sy = (top + (imgRect.top - stageRect.top)) * scaleY
      const sSize = size * scaleX
      ctx.clearRect(0, 0, canvas.width, canvas.height)
      ctx.save()
      ctx.beginPath()
      ctx.arc(48, 48, 48, 0, Math.PI * 2)
      ctx.closePath()
      ctx.clip()
      ctx.drawImage(img, sx, sy, sSize, sSize, 0, 0, 96, 96)
      ctx.restore()
    },
    async confirmCrop() {
      if (!this.cropFile) return
      this.busy = true
      this.error = ''
      this.success = ''
      try {
        const { avatar } = await uploadProfileAvatar(this.cropFile, {
          x: this.cropX,
          y: this.cropY,
          size: this.cropSize,
        }, this.managedUserId)
        if (!this.applyAvatar(avatar)) {
          throw new Error('missing_avatar_payload')
        }
        this.cancelCrop()
        this.success = this.t('profile.avatar_saved')
      } catch (e) {
        this.error = profileAvatarErrorMessage(e, this.t('profile.avatar_upload_failed'))
      } finally {
        this.busy = false
      }
    },
    async selectPreset(key) {
      this.busy = true
      this.error = ''
      this.success = ''
      try {
        const { avatar } = await setProfileAvatarPreset(key, this.managedUserId)
        if (!this.applyAvatar(avatar)) {
          throw new Error('missing_avatar_payload')
        }
        this.success = this.t('profile.avatar_saved')
      } catch (e) {
        this.error = profileAvatarErrorMessage(e, this.t('profile.avatar_preset_failed'))
      } finally {
        this.busy = false
      }
    },
    async removeAvatar() {
      this.busy = true
      this.error = ''
      this.success = ''
      try {
        const { avatar } = await removeProfileAvatar(this.managedUserId, true)
        if (!this.applyAvatar(avatar)) {
          throw new Error('missing_avatar_payload')
        }
        this.success = this.t('profile.avatar_removed')
      } catch (e) {
        this.error = profileAvatarErrorMessage(e, this.t('profile.avatar_remove_failed'))
      } finally {
        this.busy = false
      }
    },
    applyAvatar(avatar) {
      if (!avatar?.kind) return false
      const next = {
        ...avatar,
        avatar_url: bustAvatarUrl(avatar.avatar_url),
      }
      this.state = { ...this.state, ...next }
      syncGlobalUserAvatars(avatar)
      this.$emit('updated', { ...avatar, avatar_url: next.avatar_url })
      return true
    },
    startCropDrag(event) {
      this.dragging = true
      this.dragPointerId = event.pointerId
      event.currentTarget?.setPointerCapture?.(event.pointerId)
    },
    onCropDrag(event) {
      if (!this.dragging || event.pointerId !== this.dragPointerId || !this.$refs.cropStage) return
      const rect = this.$refs.cropStage.getBoundingClientRect()
      const size = Math.min(this.stageW, this.stageH) * this.cropSize
      const maxX = Math.max(1, rect.width - size)
      const maxY = Math.max(1, rect.height - size)
      const x = Math.min(maxX, Math.max(0, event.clientX - rect.left - size / 2))
      const y = Math.min(maxY, Math.max(0, event.clientY - rect.top - size / 2))
      this.cropX = maxX > 0 ? x / maxX : 0
      this.cropY = maxY > 0 ? y / maxY : 0
      this.schedulePreview()
    },
    endCropDrag(event) {
      if (event.pointerId === this.dragPointerId) {
        this.dragging = false
        this.dragPointerId = null
      }
    },
  },
}
</script>

<style scoped>
.mutqin-avatar-editor__hero {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem 1.25rem;
  align-items: center;
}
.mutqin-avatar-editor__hero-copy h3 {
  margin: 0 0 0.2rem;
  font-size: 1.05rem;
}
.mutqin-avatar-editor__hero-copy p {
  margin: 0 0 0.75rem;
  font-size: 0.88rem;
  color: var(--muted, #6b6560);
}
.mutqin-avatar-editor__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
.mutqin-avatar-editor__upload {
  margin: 0;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
}
.mutqin-avatar-editor__remove-icon { display: none; }
.mutqin-avatar-editor__presets-wrap {
  margin-top: 1rem;
  padding-top: 1rem;
  border-top: 1px solid color-mix(in srgb, var(--border, #d8d2c8) 75%, transparent);
}
.mutqin-avatar-editor__presets-label {
  margin: 0 0 0.5rem;
  font-size: 0.82rem;
  color: var(--muted, #6b6560);
}
.mutqin-avatar-editor__presets {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
}
.mutqin-avatar-editor__preset {
  width: 2.65rem;
  height: 2.65rem;
  padding: 0;
  border-radius: 999px;
  overflow: hidden;
  border: 2px solid transparent;
  background: transparent;
  transition: border-color 0.15s ease, transform 0.15s ease;
}
.mutqin-avatar-editor__preset:hover {
  transform: scale(1.04);
}
.mutqin-avatar-editor__preset.is-selected {
  border-color: var(--accent, #2f6662);
}
.mutqin-avatar-editor__preset img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.mutqin-avatar-editor__error {
  color: var(--danger, #b42318);
  margin: 0.75rem 0 0;
  font-size: 0.85rem;
}
.mutqin-avatar-editor__success {
  color: var(--success, #1f6f4a);
  margin: 0.75rem 0 0;
  font-size: 0.85rem;
}
.mutqin-avatar-crop-modal {
  position: fixed;
  inset: 0;
  z-index: 12050;
  display: grid;
  place-items: center;
  padding: 1rem;
}
.mutqin-avatar-crop-modal__backdrop {
  position: absolute;
  inset: 0;
  background: rgba(15, 12, 10, 0.55);
  backdrop-filter: blur(4px);
}
.mutqin-avatar-crop-modal__panel {
  position: relative;
  z-index: 1;
  width: min(100%, 32rem);
  max-height: min(92dvh, 44rem);
  overflow: hidden;
  background: var(--surface, #f6f7f6);
  border: 1px solid color-mix(in srgb, var(--border, #d8d2c8) 85%, transparent);
  border-radius: 1.1rem;
  box-shadow: 0 24px 64px rgba(20, 16, 12, 0.2);
  padding: 1.1rem;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}
.mutqin-avatar-crop-modal__head h4 {
  margin: 0 0 0.25rem;
  font-size: 1.05rem;
}
.mutqin-avatar-crop-modal__head p {
  margin: 0;
  font-size: 0.86rem;
  color: var(--muted, #6b6560);
}
.mutqin-avatar-crop-modal__body {
  flex: 1 1 auto;
  min-height: 0;
  overflow: auto;
  display: grid;
  gap: 1rem;
  -webkit-overflow-scrolling: touch;
}
.mutqin-avatar-editor__crop-stage {
  position: relative;
  width: 100%;
  aspect-ratio: 1;
  overflow: hidden;
  border-radius: 0.9rem;
  background: #12100e;
  touch-action: none;
  user-select: none;
}
.mutqin-avatar-editor__crop-stage img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  display: block;
  pointer-events: none;
}
.mutqin-avatar-editor__crop-window {
  position: absolute;
  top: 0;
  left: 0;
  border: 2px solid #fff;
  border-radius: 999px;
  box-shadow: 0 0 0 999px rgba(0, 0, 0, 0.48);
  cursor: grab;
  transition: width 0.12s ease, height 0.12s ease;
  will-change: transform;
}
.mutqin-avatar-editor__crop-window.is-dragging {
  cursor: grabbing;
  transition: none;
}
.mutqin-avatar-crop-modal__aside {
  display: grid;
  gap: 0.65rem;
}
.mutqin-avatar-crop-modal__preview-label {
  margin: 0;
  font-size: 0.82rem;
  color: var(--muted, #6b6560);
}
.mutqin-avatar-crop-modal__preview {
  width: 6rem;
  height: 6rem;
  border-radius: 999px;
  overflow: hidden;
  border: 2px solid color-mix(in srgb, var(--accent, #2f6662) 35%, transparent);
  box-shadow: 0 8px 24px rgba(20, 16, 12, 0.12);
}
.mutqin-avatar-crop-modal__preview canvas {
  width: 100%;
  height: 100%;
  display: block;
}
.mutqin-avatar-crop-modal__zoom-label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  font-size: 0.84rem;
  margin-bottom: 0.35rem;
}
.mutqin-avatar-crop-modal__range {
  width: 100%;
  height: 0.45rem;
  border-radius: 999px;
  appearance: none;
  background: linear-gradient(
    to right,
    var(--accent, #2f6662) 0%,
    var(--accent, #2f6662) var(--range-progress, 70%),
    color-mix(in srgb, var(--border, #d8d2c8) 60%, transparent) var(--range-progress, 70%),
    color-mix(in srgb, var(--border, #d8d2c8) 60%, transparent) 100%
  );
  cursor: pointer;
}
.mutqin-avatar-crop-modal__range::-webkit-slider-thumb {
  appearance: none;
  width: 1.15rem;
  height: 1.15rem;
  border-radius: 999px;
  border: 2px solid #fff;
  background: var(--accent, #2f6662);
  box-shadow: 0 2px 8px rgba(20, 16, 12, 0.25);
}
.mutqin-avatar-crop-modal__range::-moz-range-thumb {
  width: 1.15rem;
  height: 1.15rem;
  border-radius: 999px;
  border: 2px solid #fff;
  background: var(--accent, #2f6662);
  box-shadow: 0 2px 8px rgba(20, 16, 12, 0.25);
}
.mutqin-avatar-crop-modal__footer {
  flex: 0 0 auto;
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  justify-content: flex-end;
  padding-top: 0.35rem;
  border-top: 1px solid color-mix(in srgb, var(--border, #d8d2c8) 70%, transparent);
}
.mutqin-avatar-crop-modal__save {
  min-width: 9rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
}
@media (min-width: 640px) {
  .mutqin-avatar-crop-modal__body {
    grid-template-columns: 1fr 7.5rem;
    align-items: start;
  }
  .mutqin-avatar-crop-modal__footer {
    justify-content: space-between;
  }
  .mutqin-avatar-crop-modal__save {
    min-width: 11rem;
  }
}
</style>
