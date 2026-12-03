<template>
  <NotificationCentre ref="centre" audience="student" v-bind="$attrs" @expand="$emit('expand', $event)" @open="$emit('open', $event)" @unread-change="$emit('unread-change', $event)" @changed="$emit('changed')" />
</template>

<script>
import NotificationCentre from '../notifications/NotificationCentre.vue'

export default {
  name: 'LearnerStudentNotifications',
  components: { NotificationCentre },
  inheritAttrs: false,
  emits: ['expand', 'open', 'unread-change', 'changed'],
  methods: {
    refreshNotifications() {
      return this.$refs.centre?.refreshNotifications()
    },
  },
}
</script>
