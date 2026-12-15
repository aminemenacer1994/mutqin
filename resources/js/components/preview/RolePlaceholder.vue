<template>
  <div
    class="role-board role-board--glass"
    :class="[
      `role-board--${variant}`,
      { 'role-board--detail': detail, 'role-board--showcase': showcase },
    ]"
    aria-hidden="true"
  >
    <div class="role-board__chrome">
      <span></span>
      <span></span>
      <span></span>
      <strong>{{ heading }}</strong>
      <em v-if="showcase" class="role-board__tag">{{ t('homepage.preview.m20.boards.live') }}</em>
    </div>

    <div v-if="variant === 'teacher' && !detail" class="role-board__body">
      <div v-if="showcase" class="role-board__shell">
        <nav class="role-board__rail" aria-hidden="true">
          <span class="is-active">{{ t('homepage.preview.m20.boards.nav.class') }}</span>
          <span>{{ t('homepage.preview.m20.boards.nav.assign') }}</span>
          <span>{{ t('homepage.preview.m20.boards.nav.inbox') }}</span>
        </nav>
        <div class="role-board__main">
          <div class="role-board__stats">
            <p><b>12</b><span>{{ t('homepage.preview.m20.boards.students') }}</span></p>
            <p><b>3</b><span>{{ t('homepage.preview.m20.boards.toReview') }}</span></p>
            <p><b>1</b><span>{{ t('homepage.preview.m20.boards.overdue') }}</span></p>
          </div>
          <ul class="role-board__list">
            <li v-for="row in teacherRows" :key="row.name">
              <span class="role-board__avatar">{{ row.initial }}</span>
              <span class="role-board__who">
                <strong>{{ row.name }}</strong>
                <em>{{ row.lesson }}</em>
              </span>
              <span class="role-board__pill" :data-state="row.state">{{ row.status }}</span>
            </li>
          </ul>
        </div>
      </div>
      <template v-else>
        <div class="role-board__stats">
          <p><b>12</b><span>{{ t('homepage.preview.m20.boards.students') }}</span></p>
          <p><b>3</b><span>{{ t('homepage.preview.m20.boards.toReview') }}</span></p>
          <p><b>1</b><span>{{ t('homepage.preview.m20.boards.overdue') }}</span></p>
        </div>
        <ul class="role-board__list">
          <li v-for="row in teacherRows" :key="row.name">
            <span class="role-board__avatar">{{ row.initial }}</span>
            <span class="role-board__who">
              <strong>{{ row.name }}</strong>
              <em>{{ row.lesson }}</em>
            </span>
            <span class="role-board__pill" :data-state="row.state">{{ row.status }}</span>
          </li>
        </ul>
      </template>
    </div>

    <div v-else-if="variant === 'teacher' && detail" class="role-board__body">
      <p class="role-board__lesson">{{ t('homepage.preview.m20.boards.lessons.mulk') }}</p>
      <div class="role-board__ayahs" aria-hidden="true">
        <i v-for="n in 5" :key="`ayah-${n}`" :class="{ 'is-active': n <= 3 }"></i>
      </div>
      <div class="role-board__lines" aria-hidden="true">
        <i></i><i></i><i></i>
      </div>
      <p class="role-board__note">{{ t('homepage.preview.m20.boards.reviewBody') }}</p>
      <span class="role-board__pill" data-state="review">{{ t('homepage.preview.m20.boards.review') }}</span>
    </div>

    <div v-else-if="variant === 'student' && !detail" class="role-board__body">
      <p class="role-board__kicker">{{ t('homepage.preview.m20.boards.due') }}</p>
      <p class="role-board__lesson">{{ t('homepage.preview.m20.boards.lessons.mulk') }}</p>
      <div class="role-board__practice" aria-hidden="true">
        <span class="is-done"></span>
        <span class="is-done"></span>
        <span class="is-current"></span>
      </div>
      <div class="role-board__lines" aria-hidden="true">
        <i></i><i></i><i class="is-short"></i>
      </div>
      <div class="role-board__meter">
        <span style="width: 66%"></span>
      </div>
      <p class="role-board__meta">{{ t('homepage.preview.m20.boards.learnMeta') }}</p>
      <span class="role-board__action">{{ t('homepage.preview.m20.boards.continue') }}</span>
    </div>

    <div v-else-if="variant === 'student' && detail" class="role-board__body">
      <p class="role-board__kicker">{{ t('homepage.preview.m20.boards.feedbackTitle') }}</p>
      <p class="role-board__note">{{ t('homepage.preview.m20.boards.note') }}</p>
      <span class="role-board__pill" data-state="done">{{ t('homepage.preview.m20.boards.practising') }}</span>
    </div>

    <div v-else-if="variant === 'parent' && !detail" class="role-board__body">
      <div class="role-board__tiles">
        <div class="role-board__tile">
          <div class="role-board__person">
            <span class="role-board__avatar">A</span>
            <span class="role-board__who">
              <strong>{{ t('homepage.preview.m20.boards.child') }}</strong>
              <em>{{ t('homepage.preview.m20.boards.complete') }}</em>
            </span>
          </div>
          <p class="role-board__lesson role-board__lesson--sm">{{ t('homepage.preview.m20.boards.lessons.mulk') }}</p>
        </div>
        <div class="role-board__tile role-board__tile--note">
          <p class="role-board__kicker">{{ t('homepage.preview.m20.boards.feedbackTitle') }}</p>
          <p class="role-board__note">{{ t('homepage.preview.m20.boards.parentNote') }}</p>
        </div>
      </div>
    </div>

    <div v-else-if="variant === 'parent' && detail" class="role-board__body">
      <p class="role-board__kicker">{{ t('homepage.preview.m20.boards.messageTitle') }}</p>
      <p class="role-board__note">{{ t('homepage.preview.m20.boards.parentNote') }}</p>
      <span class="role-board__pill" data-state="done">{{ t('homepage.preview.m20.boards.complete') }}</span>
    </div>

    <div v-else class="role-board__body">
      <p class="role-board__lesson">{{ t('homepage.preview.m20.boards.learnBody') }}</p>
      <div class="role-board__lines" aria-hidden="true">
        <i></i><i></i><i class="is-short"></i>
      </div>
      <div class="role-board__meter">
        <span style="width: 40%"></span>
      </div>
      <p class="role-board__meta">{{ t('homepage.preview.m20.boards.learnMeta') }}</p>
    </div>
  </div>
</template>

<script>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

export default {
  name: 'RolePlaceholder',
  props: {
    variant: {
      type: String,
      default: 'teacher',
    },
    detail: {
      type: Boolean,
      default: false,
    },
    showcase: {
      type: Boolean,
      default: false,
    },
  },
  setup(props) {
    const { t } = useI18n();

    const heading = computed(() => {
      if (props.detail && props.variant === 'teacher') {
        return t('homepage.preview.m20.boards.reviewTitle');
      }
      if (props.detail && props.variant === 'student') {
        return t('homepage.preview.m20.boards.feedbackTitle');
      }
      if (props.detail && props.variant === 'parent') {
        return t('homepage.preview.m20.boards.messageTitle');
      }
      if (props.variant === 'student') return t('homepage.preview.m20.boards.studentTitle');
      if (props.variant === 'parent') return t('homepage.preview.m20.boards.parentTitle');
      if (props.variant === 'learn') return t('homepage.preview.m20.boards.learnTitle');
      return t('homepage.preview.m20.boards.teacherTitle');
    });

    const teacherRows = computed(() => [
      {
        initial: 'Y',
        name: t('homepage.preview.m20.boards.names.yusuf'),
        lesson: t('homepage.preview.m20.boards.lessons.mulk'),
        status: t('homepage.preview.m20.boards.review'),
        state: 'review',
      },
      {
        initial: 'A',
        name: t('homepage.preview.m20.boards.names.amina'),
        lesson: t('homepage.preview.m20.boards.lessons.yasin'),
        status: t('homepage.preview.m20.boards.practising'),
        state: 'practising',
      },
      {
        initial: 'O',
        name: t('homepage.preview.m20.boards.names.omar'),
        lesson: t('homepage.preview.m20.boards.lessons.fatihah'),
        status: t('homepage.preview.m20.boards.done'),
        state: 'done',
      },
    ]);

    return { t, heading, teacherRows };
  },
};
</script>

<style src="../../styles/preview-liquid-glass.css"></style>
<style src="./RolePlaceholder.css"></style>