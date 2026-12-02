const LIST_PANES = new Set(['home', 'learning', 'practice', 'progress', 'activity', 'messages'])

export function learnerMobileRefreshBlocked(vm = {}) {
  return Boolean(
    vm.drawerOpen
    || vm.analysisModalOpen
    || vm.assignmentSavingId,
  )
}

export async function runLearnerMobileRefresh(vm) {
  if (!vm) return
  const pane = vm.studentPane || 'home'

  if (pane === 'messages') {
    await vm.loadLearnerSupport?.()
    await vm.loadLearnerCircle?.()
    return
  }

  if (pane === 'activity') {
    await vm.loadLearningHistory?.({ quiet: true })
    await vm.fetchDashboard?.(vm.chartDays, { quiet: true, force: true })
    return
  }

  if (LIST_PANES.has(pane)) {
    await vm.fetchDashboard?.(vm.chartDays, { quiet: true, force: true })
    if (pane === 'home' || pane === 'learning') {
      await vm.loadLearnerSupport?.()
    }
    if (pane === 'practice') {
      await vm.loadAiReciteResults?.()
    }
    if (pane === 'progress') {
      await vm.reloadProgressSnapshot?.()
    }
    return
  }

  await vm.reload?.(false)
}