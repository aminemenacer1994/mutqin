<template>
  <fieldset v-if="letters.length" class="mushaf-letter-picker">
    <legend>{{ t('teacher.mushaf_letter_label') }}</legend>
    <p class="teacher-playback__hint">{{ t('teacher.mushaf_letter_hint') }}</p>
    <div class="mushaf-letter-picker__row" role="group" :aria-label="t('teacher.mushaf_letter_label')">
      <button
        type="button"
        class="mushaf-letter-picker__letter"
        :aria-pressed="modelValue == null ? 'true' : 'false'"
        @click="$emit('update:modelValue', null)"
      >{{ t('teacher.mushaf_letter_whole') }}</button>
      <div class="mushaf-letter-picker__letters" dir="rtl" lang="ar">
        <button
          v-for="letter in letters"
          :key="letter.index"
          type="button"
          class="mushaf-letter-picker__letter"
          lang="ar"
          dir="rtl"
          :aria-pressed="modelValue === letter.index ? 'true' : 'false'"
          @click="$emit('update:modelValue', letter.index)"
        >{{ letter.glyph }}</button>
      </div>
    </div>
  </fieldset>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { arabicWordLetters } from '../../scripts/teacher/arabicWordLetters.js'

export default {
  name: 'MushafLetterPicker',
  mixins: [i18nMixin],
  props: {
    text: { type: String, default: '' },
    modelValue: { type: Number, default: null },
  },
  emits: ['update:modelValue'],
  computed: {
    letters() {
      return arabicWordLetters(this.text)
    },
  },
}
</script>
