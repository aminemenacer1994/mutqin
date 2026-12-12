<template>
  <main class="teacher-sign-in-state">
    <h1>{{ $t('teacher.session_expired_title') }}</h1>
    <a class="btn btn-primary" href="/login">{{ $t('ui.login') }}</a>
  </main>
</template>

<style scoped>
.teacher-sign-in-state { width: min(28rem, calc(100% - 2rem)); margin: 4rem auto; padding: 2rem; border: 1px solid var(--border); border-radius: 1rem; background: var(--surface); color: var(--text); }
h1 { font-size: 1.4rem; margin-bottom: 1.5rem; }
</style>
