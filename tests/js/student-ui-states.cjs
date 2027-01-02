/* Component fixtures and read-only local workflows. QA fixtures never submit learning,
 * account changes, messages or payments. This complements student-ui-responsive.cjs. */
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8000'
const out = path.resolve('scratch/student-redesign/states')
const report = { checks: [], errors: [], screenshots: [] }
const check = (condition, label) => { assert.ok(condition, label); report.checks.push(label) }
async function login(page, email = 'org.demo.halaqa.student1@example.com', password = 'OrganisationDemo1!') {
  await page.goto(`${base}/login`)
  await page.locator('input[type=email]').fill(email)
  await page.locator('input[type=password]').fill(password)
  await page.getByRole('button', { name: /login/i }).click()
  await page.waitForURL(u => u.pathname !== '/login')
}
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const { buildWorkspaceAiReciteResultView } = await import('../../resources/js/scripts/workspaceAiRecite/buildWorkspaceAiReciteResultView.js')
  const locale = JSON.parse(fs.readFileSync('resources/js/locales/en.json', 'utf8'))
  const t = (key, params = {}) => {
    const value = key.split('.').reduce((v, k) => v?.[k], locale)
    return typeof value === 'string' ? value.replace(/\{(\w+)\}/g, (m, k) => params[k] ?? m) : key
  }
  // The same four-word fixture used in workspace-ai-recite-result-view.test.mjs.
  const result = buildWorkspaceAiReciteResultView({
    result: { wordStatuses: [
      { text: 'بِسْمِ', status: 'correct', ayahNumber: 1, ayahWordIndex: 0 },
      { text: 'اللَّهِ', status: 'correct', ayahNumber: 1, ayahWordIndex: 1 },
      { text: 'الرَّحْمَٰنِ', status: 'partial', ayahNumber: 1, ayahWordIndex: 2 },
      { text: 'الرَّحِيمِ', status: 'incorrect', ayahNumber: 1, ayahWordIndex: 3 },
    ], accuracyScore: 75, colorCounts: { green: 2, amber: 1, red: 1, black: 0, gray: 0 }, durationSeconds: 42 },
    surahName: 'Al-Fatiha', rangeStart: 1, rangeEnd: 1,
  }, t)
  const browser = await chromium.launch()
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' })
  page.on('pageerror', e => report.errors.push(e.message))
  await page.route('**/api/profile/locale', r => r.fulfill({ json: { success: true } }))
  const shot = async name => { const file = `${out}/${name}.png`; await page.screenshot({ path: file, fullPage: true }); report.screenshots.push(file) }
  const vm = async (action, value) => page.evaluate(({ action, value }) => {
    const vm = document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy
    if (action === 'assignments') return vm.supportAssignments.map(row => ({ id: row.id, status: row.status, review: row.review_state, workflow: row.workflow_state }))
    if (action === 'details') vm.$refs.learnerTeacherSection.openAssignmentDetail(vm.supportAssignments.find(r => r.id === value))
    if (action === 'analysis') { vm.analysisView = value; vm.analysisSourceKind = 'attempt'; vm.analysisLoading = false; vm.analysisError = false; vm.analysisModalOpen = true }
    if (action === 'plan') {
      const row = vm.supportAssignments[0]
      const next = { id: 9001, recipient_id: row.id, label: vm.assignmentRangeLabel(row), display_status: 'upcoming', activity: 'hifz', hifz_category: 'sabaq' }
      vm.support = { ...vm.support, learning_plan: { id: 9000, title: 'QA: a long learning plan title with a clear next milestone', student_goal: 'QA: steady memorisation and review', teacher_name: row.teacher_name, status: value,
        progress: { completed: 2, total: 6, validated_memorised_ayahs: 7, upcoming_lessons: 3, revision_due: 1 }, next_milestone: next,
        items: [next, { ...next, id: 9002, label: vm.assignmentRangeLabel(vm.supportAssignments[1]), display_status: 'planned' }] } }
    }
    if (action === 'fixture') {
      const row = { ...vm.supportAssignments[0], id: 9900, status: value.status, review_state: value.review || null, display_status: value.display || value.status,
        workflow_state: value.workflow || 'practice_required', started_at: value.status === 'in_progress' ? '2026-01-01T10:00:00Z' : null,
        assignment: { ...vm.supportAssignments[0].assignment, due_at: value.status === 'overdue' ? '2020-01-01T10:00:00Z' : '2099-01-01T10:00:00Z' } }
      vm.support = { ...vm.support, assignments: [row, ...vm.supportAssignments.filter(item => item.id !== 9900)] }
      vm.$nextTick(() => vm.$refs.learnerTeacherSection.openAssignmentDetail(row))
      return !['cancelled', 'reassigned'].includes(value.status) || vm.$refs.learnerTeacherSection.primaryAction(row) === null
    }
    if (action === 'assessment') vm.promptSupportAssignmentCompletion(vm.supportAssignments[0])
  }, { action, value })
  try {
    await login(page)
    await page.goto(`${base}/dashboard?tab=learning`)
    await page.locator('[data-student-assignment-row]').first().waitFor()
    const assignments = await vm('assignments')
    report.assignmentStates = assignments
    for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
      await page.setViewportSize({ width, height: 900 })
      for (const row of assignments) {
        await vm('details', row.id)
        const dialog = page.locator('[data-testid=learner-assignment-detail-modal]:visible')
        await dialog.waitFor()
        const box = await dialog.locator('.modal-content').boundingBox()
        check(box.x >= -1 && box.x + box.width <= width + 1 && box.height <= 901, `assignment ${row.status}/${row.review}/${width}: contained`)
        check((await dialog.locator('.modal-body').innerText()).length > 30, `assignment ${row.id}/${width}: content rendered`)
        if ([390, 1440].includes(width)) await shot(`assignment-${row.id}-${width}`)
        await page.keyboard.press('Escape')
        await dialog.waitFor({ state: 'hidden' })
      }
    }
    await page.setViewportSize({ width: 390, height: 844 })
    for (const fixture of [
      { status: 'in_progress' }, { status: 'overdue' },
      { status: 'pending', review: 'needs_correction', workflow: 'correction_required' },
      { status: 'cancelled' }, { status: 'reassigned' },
    ]) {
      check(await vm('fixture', fixture), `${fixture.status}: cancelled and reassigned work cannot start`)
      const dialog = page.locator('[data-testid=learner-assignment-detail-modal]:visible')
      await dialog.waitFor()
      await shot(`fixture-${fixture.status}-${fixture.review || 'none'}-390`)
      await page.keyboard.press('Escape')
      await dialog.waitFor({ state: 'hidden' })
    }
    for (const status of ['active', 'paused', 'completed']) {
      await vm('plan', status)
      await page.locator('.learner-my-plan').waitFor()
      check(await page.locator('.learner-my-plan__week-item').count() === 1, `plan/${status}: highlighted milestone is not duplicated`)
      await page.setViewportSize({ width: 390, height: 844 })
      await shot(`plan-${status}-390`)
    }
    // Exercise Home content that is absent from the demo account's normal view.
    await page.evaluate(() => { window.__studentQaHomeSupport = document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy.support })
    for (const state of ['due', 'feedback', 'empty']) {
      await page.evaluate(state => {
        const vm = document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy
        const base = window.__studentQaHomeSupport
        const assignments = base.assignments.map((row, index) => ({ ...row, status: state === 'due' && index === 0 ? 'overdue' : 'pending', review_state: null, assignment: { ...row.assignment, due_at: state === 'due' && index === 0 ? '2020-01-01T10:00:00Z' : '2099-01-01T10:00:00Z' } }))
        vm.support = { ...base, assignments: state === 'empty' ? [] : assignments, learning_plan: null, learning: { ...base.learning, feedback_inbox: state === 'feedback' ? [{ id: 999999, recipient_id: assignments[0].id, unread: true, created_at: new Date().toISOString(), task_title: 'QA teacher feedback with a longer assignment title', preview: 'Review the teacher feedback before continuing your practice.' }] : [] } }
      }, state)
      await page.locator('[data-teacher-nav=home]:visible').click()
      for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
        await page.setViewportSize({ width, height: 900 })
        await page.evaluate(() => window.scrollTo(0, 0))
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `home/${state}/${width}: no overflow`)
        const promoted = page.locator('[data-testid=dashboard-home-next-action]:visible')
        check(state === 'empty' ? await promoted.count() === 0 : await promoted.evaluate(e => e.classList.contains('teacher-pane')), `home/${state}/${width}: teacher card or empty state`)
        if ([390, 1440].includes(width)) await shot(`home-${state}-${width}`)
      }
    }
    await page.evaluate(() => { document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy.support = window.__studentQaHomeSupport; delete window.__studentQaHomeSupport })
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('[data-teacher-nav=settings]:visible').click()
    const settingsTabs = page.locator('.learner-settings__tab')
    check(await settingsTabs.count() >= 3, 'profile: profile, connections and preferences remain reachable')
    for (let i = 0; i < await settingsTabs.count(); i++) {
      await settingsTabs.nth(i).click()
      check(await settingsTabs.nth(i).getAttribute('aria-selected') === 'true', `profile tab ${i}: selected state`)
      check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `profile tab ${i}: no overflow`)
      await shot(`profile-section-${i}-390`)
      const closePanel = page.locator('.teacher-account__sheet-close:visible')
      if (await closePanel.count()) {
        await closePanel.click()
        check(await settingsTabs.nth(i).evaluate(e => e === document.activeElement), `profile tab ${i}: close restores focus`)
      }
    }
    await settingsTabs.first().click()
    const name = page.locator('.learner-settings input[autocomplete=name]:visible')
    await name.waitFor()
    const previous = await name.inputValue()
    const save = page.locator('.learner-settings__form:visible button[type=submit]').first()
    check(await save.isDisabled(), 'profile: unchanged account cannot be saved')
    await name.fill(previous + ' QA')
    check(await save.isEnabled(), 'profile: changed account can be saved')
    await name.fill(previous)
    // Test native radio and unsaved-draft protection without submitting an assessment.
    await vm('assessment')
    const assessment = page.locator('.learner-self-assessment[role=dialog]:visible')
    await assessment.waitFor()
    await assessment.locator('input[type=radio]').first().check({ force: true })
    await assessment.locator('textarea').fill('Unsaved QA reflection')
    await page.keyboard.press('Escape')
    await assessment.locator('.teacher-dialog__discard').waitFor()
    await assessment.getByRole('button', { name: /keep editing/i }).click()
    check(await assessment.locator('textarea').inputValue() === 'Unsaved QA reflection', 'assessment: keep editing preserves draft')
    await page.keyboard.press('Escape')
    await assessment.getByRole('button', { name: /discard/i }).click()
    await assessment.waitFor({ state: 'hidden' })
    // Unlock only the local component fixture; no server permission or account is changed.
    await page.evaluate(() => { window.mutqinEntitlements = { ...window.mutqinEntitlements, features: { ...window.mutqinEntitlements?.features, analytics: 'advanced' } } })
    for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
      await page.setViewportSize({ width, height: 900 })
      await vm('analysis', result)
      const dialog = page.locator('.student-recite-result [role=dialog]')
      await dialog.waitFor()
      check(await page.locator('.student-word-legend').count() === 1, `recitation/${width}: one word-status legend`)
      check(await page.locator('.wrr-weak__verse[dir=rtl][lang=ar]').count() === 1, `recitation/${width}: one ayah per row, Arabic and RTL preserved`)
      await page.locator('#workspaceReciteAiDetailsToggle').click()
      check(await page.locator('.student-word-legend').count() === 1, `recitation/${width}: expanded details do not duplicate legend`)
      const bounds = await dialog.boundingBox()
      check(bounds.x >= -1 && bounds.x + bounds.width <= width + 1 && bounds.height <= 901, `recitation/${width}: dialog contained`)
      await page.locator('.student-recite-result .post-session-simple__body').evaluate(e => { e.scrollTop = 0 });
      check(await page.locator('.student-recite-result .wrr-score').isVisible(), `recitation/${width}: score remains visible`);
      await shot(`recitation-${width}`)
      await page.keyboard.press('Escape')
      await dialog.waitFor({ state: 'hidden' })
    }
    const unchecked = structuredClone(result)
    delete unchecked.focusAyahRows[0].parts[0].tone
    await vm('analysis', unchecked)
    await page.locator('.student-recite-result [role=dialog]').waitFor()
    check(await page.locator('.wrr-weak__word[data-tone=unchecked]').count() > 0, 'recitation: missing word status stays unchecked')
    await page.keyboard.press('Escape')
    await page.goto(`${base}/profile#delete-account`)
    await page.locator('[data-student-profile]').waitFor()
    for (const locale of ['en', 'ar']) {
      await page.evaluate(l => window.mutqinSetLocale(l), locale)
      for (const theme of ['light', 'dark']) {
        await page.evaluate(t => { document.documentElement.dataset.theme = t }, theme)
        for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
          await page.setViewportSize({ width, height: 900 })
          const result = await page.locator('[data-student-profile]').evaluate(root => ({
            overflow: document.documentElement.scrollWidth - innerWidth,
            actions: [...root.querySelectorAll('.student-action')].filter(e => e.getClientRects().length).map(e => ({
              label: e.getAttribute('aria-label'), icon: Boolean(e.querySelector('.bi')), width: e.getBoundingClientRect().width, height: e.getBoundingClientRect().height,
              labelWidth: e.querySelector('.student-action__label')?.getBoundingClientRect().width,
            })),
          }))
          check(result.overflow <= 1, `standalone profile/${width}/${theme}/${locale}: no overflow`)
          check(result.actions.every(a => a.label && a.icon && a.width >= 43 && a.height >= 43), `standalone profile/${width}/${theme}/${locale}: accessible actions`)
          if (width < 768) check(result.actions.every(a => a.width <= 46 && (a.labelWidth == null || a.labelWidth <= 1)), `standalone profile/${width}/${theme}/${locale}: icon-only actions`)
          if ([390, 1440].includes(width)) await shot(`account-${width}-${theme}-${locale}`)
        }
      }
    }
    await page.evaluate(() => window.mutqinSetLocale('en'))
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('[data-open-delete-dialog]').click()
    const deletion = page.locator('[data-delete-dialog]')
    await deletion.waitFor({ state: 'visible' })
    await page.locator('[data-delete-step-next]').click()
    check(await page.locator('[data-delete-submit]').isDisabled(), 'account deletion: explicit confirmation required')
    await page.locator('[data-delete-confirm-input]').fill('DELETE')
    check(await page.locator('[data-delete-submit]').isEnabled(), 'account deletion: valid confirmation enables action')
    await shot('account-deletion-confirmation')
    await page.keyboard.press('Escape')
  } finally {
    fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify(report, null, 2))
    await browser.close()
    console.log(JSON.stringify({ checks: report.checks.length, errors: report.errors }, null, 2))
  }
  assert.deepEqual(report.errors, [])
}
main().catch(e => { console.error(e); process.exitCode = 1 })
