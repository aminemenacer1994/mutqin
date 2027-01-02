<template>
  <article :id="`learner-task-card-${view.item.id}`" class="teacher-homework-card teacher-task-row" :class="view.tone" data-student-assignment-row role="listitem">
    <span class="teacher-task-row__icon" aria-hidden="true"><i class="bi" :class="view.icon"></i></span>
    <div class="teacher-task-row__copy">
      <button type="button" class="teacher-task-row__open" @click="$emit('details')"><span class="teacher-task-row__student">{{ view.range }}</span></button>
      <div class="student-assignment-meta">
        <span>{{ view.family }}</span><span class="teacher-pill" :class="view.statusClass">{{ view.status }}</span>
        <span v-if="view.context">{{ view.context }}</span><span v-if="view.due">{{ view.due }}</span>
      </div>
      <div v-if="view.progress != null" class="teacher-task-breakdown__progress-bar" role="progressbar" :aria-valuenow="view.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="view.progressLabel"><span :style="{width:`${view.progress}%`}"></span></div>
      <small v-if="view.progressLabel" class="teacher-meta">{{ view.progressLabel }}</small>
      <p v-if="view.feedback" class="teacher-meta">{{ view.feedback }}</p>
    </div>
    <div class="teacher-task-row__aside"><LearnerAssignmentActions :primary="view.primary" :busy="view.busy" :listen-href="view.listenHref" :show-details="view.showDetails" icon-only @primary="$emit('primary')" @details="$emit('details')" /></div>
  </article>
</template>
<script>
import LearnerAssignmentActions from './LearnerAssignmentActions.vue'
export default {
  name: 'LearnerAssignmentRow',
  components: { LearnerAssignmentActions },
  props: { view: { type: Object, required: true } },
  emits: ['primary','details'],
}
</script>
