<template>
  <span class="teacher-wording-match" @click.stop>
    <span class="teacher-wording-match__label"><slot /></span>
    <AccessibleTooltip
      :text="t('teacher.wording_match_tip')"
      clickable
      root-class="teacher-wording-match__tip-wrap"
    >
      <button
        type="button"
        class="teacher-wording-match__info"
        :aria-label="t('teacher.wording_match_info')"
      >
        <i class="bi bi-info-circle" aria-hidden="true"></i>
      </button>
      <template #content>
        {{ t('teacher.wording_match_tip') }}<span v-if="detail" class="teacher-wording-match__formula">{{ detail }}</span>
      </template>
    </AccessibleTooltip>
  </span>
</template>

<script>
import AccessibleTooltip from '../shared/AccessibleTooltip.vue'
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'TeacherWordingMatch',
  components: { AccessibleTooltip },
  mixins: [i18nMixin],
  props: {
    detail: { type: String, default: '' },
  },
}
</script>