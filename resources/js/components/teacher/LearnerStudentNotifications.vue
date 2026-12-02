<template>
  <NotificationCentre audience="student" v-bind="$attrs" @expand="$emit('expand', $event)" @open="$emit('open', $event)" @unread-change="$emit('unread-change', $event)" />
</template>

<script>
import NotificationCentre from '../notifications/NotificationCentre.vue'

export default {
  name: 'LearnerStudentNotifications',
  components: { NotificationCentre },
  inheritAttrs: false,
  emits: ['expand', 'open', 'unread-change'],
}
</script>