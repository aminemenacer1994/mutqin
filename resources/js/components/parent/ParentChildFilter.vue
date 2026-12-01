<template>
  <div
    v-if="children.length"
    ref="root"
    class="parent-child-select"
    :class="{ 'is-open': open }"
  >
    <button
      type="button"
      class="parent-child-select__trigger"
      :aria-expanded="open ? 'true' : 'false'"
      aria-haspopup="listbox"
      :aria-controls="listId"
      @click="toggle"
      @keydown="onTriggerKeydown"
    >
      <span class="parent-child-select__trigger-avatar" aria-hidden="true">
        <ProfileAvatar
          v-if="selectedChild"
          :name="selectedChild.name"
          :avatar-url="selectedChild.avatar_url"
          :initials="selectedChild.avatar_initials"
          size="sm"
        />
        <i v-else class="bi bi-people"></i>
      </span>
      <span class="parent-child-select__label">{{ triggerLabel }}</span>
      <i class="bi bi-chevron-down parent-child-select__chevron" aria-hidden="true"></i>
    </button>
    <ul
      v-if="open"
      :id="listId"
      class="parent-child-select__menu"
      role="listbox"
      :aria-label="t('parent.child_filter')"
      @keydown="onMenuKeydown"
    >
      <li
        v-if="allowAll"
        role="option"
        :aria-selected="!selectedId ? 'true' : 'false'"
        :class="{ 'is-active': !selectedId }"
      >
        <button type="button" @mousedown.prevent="pick(null)">
          <span class="parent-child-select__option-avatar" aria-hidden="true"><i class="bi bi-people"></i></span>
          <span class="parent-child-select__option-copy">{{ t('parent.child_all') }}</span>
        </button>
      </li>
      <li
        v-for="(child, index) in children"
        :key="child.id"
        role="option"
        :aria-selected="selectedId === child.id ? 'true' : 'false'"
        :class="{ 'is-active': selectedId === child.id, 'is-highlighted': highlighted === index }"
      >
        <button type="button" @mousedown.prevent="pick(child.id)">
          <ProfileAvatar
            class="parent-child-select__option-avatar"
            :name="child.name"
            :avatar-url="child.avatar_url"
            :initials="child.avatar_initials"
            size="sm"
          />
          <span class="parent-child-select__option-copy">{{ child.name }}</span>
        </button>
      </li>
    </ul>
  </div>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { childById } from '../../scripts/parent/childSelection'

let uid = 0

export default {
  name: 'ParentChildFilter',
  components: { ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    children: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    allowAll: { type: Boolean, default: true },
  },
  emits: ['select'],
  data() {
    uid += 1
    return {
      open: false,
      highlighted: 0,
      listId: `parent-child-select-${uid}`,
    }
  },
  computed: {
    selectedChild() {
      return childById(this.children, this.selectedId)
    },
    triggerLabel() {
      if (this.selectedChild) return this.selectedChild.name
      if (this.allowAll) return this.t('parent.child_all')
      return this.t('parent.child_filter')
    },
    optionCount() {
      return this.children.length + (this.allowAll ? 1 : 0)
    },
  },
  watch: {
    open(value) {
      if (!value) return
      const selectedIndex = this.children.findIndex((row) => row.id === this.selectedId)
      if (selectedIndex >= 0) {
        this.highlighted = this.allowAll ? selectedIndex + 1 : selectedIndex
      } else {
        this.highlighted = 0
      }
    },
  },
  mounted() {
    document.addEventListener('pointerdown', this.onDocumentPointerDown)
  },
  beforeUnmount() {
    document.removeEventListener('pointerdown', this.onDocumentPointerDown)
  },
  methods: {
    toggle() {
      this.open = !this.open
    },
    close() {
      this.open = false
    },
    pick(id) {
      this.close()
      this.$emit('select', id || null)
    },
    onDocumentPointerDown(event) {
      if (!this.open) return
      const root = this.$refs.root
      if (root && !root.contains(event.target)) this.close()
    },
    moveHighlight(delta) {
      if (!this.optionCount) return
      this.highlighted = (this.highlighted + delta + this.optionCount) % this.optionCount
    },
    pickHighlighted() {
      if (this.allowAll && this.highlighted === 0) {
        this.pick(null)
        return
      }
      const index = this.allowAll ? this.highlighted - 1 : this.highlighted
      const child = this.children[index]
      if (child) this.pick(child.id)
    },
    onTriggerKeydown(event) {
      if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
        event.preventDefault()
        if (!this.open) this.open = true
        else if (event.key === 'Enter' || event.key === ' ') this.pickHighlighted()
      }
      if (event.key === 'Escape') this.close()
    },
    onMenuKeydown(event) {
      if (event.key === 'Escape') {
        event.preventDefault()
        this.close()
        return
      }
      if (event.key === 'ArrowDown') {
        event.preventDefault()
        this.moveHighlight(1)
      }
      if (event.key === 'ArrowUp') {
        event.preventDefault()
        this.moveHighlight(-1)
      }
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault()
        this.pickHighlighted()
      }
    },
  },
}
</script>