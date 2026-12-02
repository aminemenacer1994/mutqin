<template>
  <span class="teacher-wording-match" @click.stop>
    <span class="teacher-wording-match__label"><slot /></span>
    <AccessibleInfoTip
      :text="t('teacher.wording_match_tip')"
      :label="t('teacher.wording_match_info')"
      button-class="teacher-wording-match__info"
      root-class="teacher-wording-match__tip-wrap"
    >
      <template #content>
        {{ t('teacher.wording_match_tip') }}<span v-if="detail" class="teacher-wording-match__formula">{{ detail }}</span>
      </template>
    </AccessibleInfoTip>
  </span>
</template>

<script>
import AccessibleInfoTip from '../shared/AccessibleInfoTip.vue'
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'TeacherWordingMatch',
  components: { AccessibleInfoTip },
  mixins: [i18nMixin],
  props: {
    detail: { type: String, default: '' },
  },
}
</script>