<template>
  <section v-if="open" class="teacher-beta-orientation" aria-labelledby="teacher-beta-orientation-title">
    <p class="teacher-beta-orientation__kicker">{{ t('teacher.private_beta_badge') }}</p>
    <h2 id="teacher-beta-orientation-title">{{ t('teacher.beta_preview_title') }}</h2>
    <p>{{ t('teacher.beta_preview_body') }}</p>
    <h3>{{ t('teacher.beta_preview_tour') }}</h3>
    <ol>
      <li v-for="item in areas" :key="item.id">
        <button type="button" @click="$emit('open', item.id)">
          <strong>{{ t(item.title) }}</strong>
          <span>{{ t(item.body) }}</span>
        </button>
      </li>
    </ol>
    <button type="button" class="teacher-beta-orientation__dismiss" @click="dismiss">{{ t('teacher.beta_preview_done') }}</button>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

const STORAGE_KEY = 'mutqin_teacher_beta_orientation_hidden'

export default {
  name: 'TeacherBetaOrientation',
  mixins: [i18nMixin],
  emits: ['open'],
  data() {
    return {
      open: true,
      areas: [
        { id: 'overview', title: 'teacher.beta_area_overview_title', body: 'teacher.beta_area_overview_body' },
        { id: 'students', title: 'teacher.beta_area_students_title', body: 'teacher.beta_area_students_body' },
        { id: 'assignments', title: 'teacher.beta_area_assignments_title', body: 'teacher.beta_area_assignments_body' },
        { id: 'plans', title: 'teacher.beta_area_plans_title', body: 'teacher.beta_area_plans_body' },
        { id: 'messages', title: 'teacher.beta_area_messages_title', body: 'teacher.beta_area_messages_body' },
        { id: 'attendance', title: 'teacher.beta_area_attendance_title', body: 'teacher.beta_area_attendance_body' },
        { id: 'settings', title: 'teacher.beta_area_settings_title', body: 'teacher.beta_area_settings_body' },
      ],
    }
  },
  mounted() {
    try {
      this.open = window.localStorage.getItem(STORAGE_KEY) !== '1'
    } catch {
      this.open = true
    }
  },
  methods: {
    dismiss() {
      this.open = false
      try {
        window.localStorage.setItem(STORAGE_KEY, '1')
      } catch {
        /* ignore */
      }
    },
  },
}
</script>

<style scoped>
.teacher-beta-orientation {
  margin: 0 0 1.25rem;
  padding: 1rem 1.1rem;
  border-radius: 16px;
  border: 1px solid color-mix(in srgb, var(--accent, #8b5e3c) 28%, var(--border, #e7dfd4));
  background: color-mix(in srgb, var(--accent, #8b5e3c) 8%, var(--surface, #fffdfb));
  font-family: var(--font-ui, "Plus Jakarta Sans", system-ui, sans-serif);
}
.teacher-beta-orientation__kicker {
  margin: 0 0 0.35rem;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}
.teacher-beta-orientation h2,
.teacher-beta-orientation h3,
.teacher-beta-orientation p { margin: 0 0 0.55rem; }
.teacher-beta-orientation ol { margin: 0 0 0.75rem; padding: 0; list-style: none; display: grid; gap: 0.45rem; }
.teacher-beta-orientation li { margin: 0; }
.teacher-beta-orientation button {
  display: block;
  width: 100%;
  border: 1px solid color-mix(in srgb, var(--accent, #8b5e3c) 22%, var(--border, #e7dfd4));
  border-radius: 12px;
  background: var(--surface, #fff);
  padding: 0.7rem 0.8rem;
  font: inherit;
  color: inherit;
  text-align: start;
  cursor: pointer;
}
.teacher-beta-orientation button strong { display: block; font-weight: 700; }
.teacher-beta-orientation li span { display: block; margin-top: 0.15rem; font-weight: 400; color: var(--muted, #6d6258); }
.teacher-beta-orientation__dismiss { text-decoration: none; font-weight: 600; }
</style>
