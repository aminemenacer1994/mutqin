<template>
  <TeacherTabularImportWizard
    kind="assignment"
    :open="open"
    @close="$emit('close')"
    @finished="$emit('finished')"
    @view-records="$emit('view-records')"
  />
</template>

<script>
import TeacherTabularImportWizard from './TeacherTabularImportWizard.vue'

export default {
  name: 'TeacherAssignmentImportWizard',
  components: { TeacherTabularImportWizard },
  props: {
    open: { type: Boolean, default: false },
  },
  emits: ['close', 'finished', 'view-records'],
}
</script>
