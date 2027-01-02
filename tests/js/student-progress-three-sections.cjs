/* Read-only browser checks for the student Progress sections and Homework layout. */
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8000'
const out = path.resolve('scratch/student-redesign/three-sections')
const checks = []
const errors = []
const check = (ok, message) => { assert.ok(ok, message); checks.push(message) }
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch()
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
  page.on('pageerror', e => errors.push(e.message))
  await page.route('**/api/profile/locale', r => r.fulfill({ json: { success: true } }))
  try {
    await page.goto(`${base}/login`)
    await page.locator('input[type=email]').fill(process.env.MUTQIN_QA_STUDENT_EMAIL || 'org.demo.halaqa.student1@example.com')
    await page.locator('input[type=password]').fill(process.env.MUTQIN_QA_PASSWORD || 'OrganisationDemo1!')
    await page.getByRole('button', { name: /login/i }).click()
    await page.waitForURL(u => u.pathname !== '/login')
    await page.goto(`${base}/dashboard?tab=progress`)
    await page.locator('#studentWorkspace.student-ui').waitFor()
    await page.locator('[role=tablist].student-progress__contents').waitFor()
    await page.waitForFunction(() => {
      const vm = document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy
      return vm && vm.progressSnapshot && !vm.progressSnapshotLoading && !vm.aiReciteLoading
    }, null, { timeout: 60000 })
    const tabs = page.locator('.student-progress__contents [role=tab]')
    check(JSON.stringify(await tabs.allTextContents()) === JSON.stringify(['Recitation', 'Notes', 'Assignments']), 'exactly the requested Progress sections')
    const testIds = ['progress-recitation', 'progress-feedback', 'progress-assignments']
    for (const locale of ['en', 'ar']) {
      await page.evaluate(l => window.mutqinSetLocale(l), locale)
      await page.waitForFunction(l => document.documentElement.lang === l, locale)
      for (const theme of ['light', 'dark']) {
        await page.evaluate(t => { document.documentElement.dataset.theme = t }, theme)
        for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
          await page.setViewportSize({ width, height: 900 })
          for (let i = 0; i < testIds.length; i++) {
            await tabs.nth(i).click()
            const panel = page.locator(`#${testIds[i]}`)
            check(await panel.isVisible(), `${locale}/${theme}/${width}/${testIds[i]}: selected panel visible`)
            check(await tabs.nth(i).getAttribute('aria-selected') === 'true', `${locale}/${theme}/${width}/${testIds[i]}: selected tab`)
            check(await page.locator('.student-progress__zone:visible').count() === 1, `${locale}/${theme}/${width}/${testIds[i]}: only one panel visible`)
            check(await page.locator('.student-progress__window:visible').count() === 1, `${locale}/${theme}/${width}/${testIds[i]}: date scope stays visible`)
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${locale}/${theme}/${width}/${testIds[i]}: no overflow`)
            if ([390, 1440].includes(width)) await page.screenshot({ path: path.join(out, `${testIds[i]}-${width}-${theme}-${locale}.png`), fullPage: true })
          }
        }
      }
    }
    await page.evaluate(() => window.mutqinSetLocale('en'))
    await page.setViewportSize({ width: 1440, height: 900 })
    await tabs.nth(0).click()
    await tabs.nth(0).focus()
    await page.keyboard.press('ArrowRight')
    check(await tabs.nth(1).evaluate(e => e === document.activeElement && e.getAttribute('aria-selected') === 'true'), 'keyboard: ArrowRight selects and focuses Notes')
    await page.keyboard.press('End')
    check(await tabs.nth(2).evaluate(e => e === document.activeElement && e.getAttribute('aria-selected') === 'true'), 'keyboard: End selects Assignments')
    check(new URL(page.url()).searchParams.get('progress_section') === 'progress-assignments', 'selected section is reflected in URL')
    await page.reload()
    await page.locator('#studentWorkspace.student-ui').waitFor()
    check(await page.locator('#progress-assignments').isVisible(), 'reload restores the selected section')
    await page.goto(`${base}/dashboard?tab=progress&progress_section=progress-memorisation`)
    await page.locator('#studentWorkspace.student-ui').waitFor()
    await page.waitForFunction(() => {
      const vm = document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy
      return vm && vm.progressSnapshot && !vm.progressSnapshotLoading && !vm.aiReciteLoading
    }, null, { timeout: 60000 })
    check(await page.locator('#progress-recitation').isVisible(), 'old memorisation link resolves to Recitation')
    // Preserve AI revision suggestions inside Recitation without changing account entitlements.
    await page.evaluate(() => {
      const vm = document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy
      window.mutqinEntitlements = { ...window.mutqinEntitlements, features: { ...window.mutqinEntitlements?.features, analytics: 'advanced' } }
      vm.entitlementTick += 1
      vm.progressSnapshot = { ...vm.progressSnapshot, improve: { ...vm.progressSnapshot.improve, ai_revision: { authority: 'ai_suggestion', is_tajweed: false, items: [{ surah_number: 1, ayah_number: 1, label: 'QA revision passage', difference_attempts: 2, practice: { tool: 'revise', surah_number: 1, ayah_start: 1, ayah_end: 1 } }] } } }
    })
    const suggestions = page.locator('#progress-recitation .student-progress__insights')
    await suggestions.locator('summary').click()
    const revision = suggestions.locator('[data-testid=ai-revision-practice]')
    check(await revision.isVisible(), 'recitation: suggested revision remains reachable')
    check((await revision.getAttribute('href')).includes('goal=revise'), 'recitation: suggested revision keeps its practice target')
    await suggestions.locator('summary').click()
    // Local, read-only fixture for the incomplete recitation result shown in the brief.
    await page.evaluate(() => {
      const vm = document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy
      vm.aiReciteStats = { total_attempts: 1, ayahs_tested: 2, recent_attempts: [{ id: 9998, surah_number: 1, surah_name: 'Al-Fatihah', ayah_start: 1, ayah_end: 2, accuracy_percent: 67, has_word_alignment: false, feedback: { quality: 'incomplete' }, occurred_at: '2026-12-20T12:00:00Z' }] }
      vm.expandedDetailCache = { ...vm.expandedDetailCache, 9998: { incomplete: true, ayahs: [
        { number: 1, counts: { evaluated: 0 }, needsAttention: false, reference: [{ text: 'بِسْمِ', state: 'unchecked', labelKey: 'dashboard.word_unassessed' }], reviewWords: [] },
        { number: 2, counts: { evaluated: 0 }, needsAttention: false, reference: [{ text: 'الْحَمْدُ', state: 'unchecked', labelKey: 'dashboard.word_unassessed' }], reviewWords: [] },
      ] } }
    })
    const recitationCard = page.locator('.dash-fb-card:visible').first()
    await recitationCard.waitFor()
    check((await recitationCard.innerText()).includes('67%'), 'recitation: original wording match remains visible')
    check((await recitationCard.innerText()).split('This check was incomplete').length === 2, 'recitation: incomplete check is explained once')
    check((await recitationCard.innerText()).includes('not Tajweed or pronunciation'), 'recitation: AI result is not presented as a pronunciation grade')
    const scoreLayout = await recitationCard.locator('.dash-fb-card__score').evaluate(e => getComputedStyle(e).display)
    check(scoreLayout === 'flex', 'recitation: score and label are structured')
    await recitationCard.locator('.dash-fb-card__open').click()
    const review = page.locator('.dash-progress-modal[role=dialog]:visible')
    await review.waitFor()
    check(await review.locator('.dash-progress-modal__ayah').count() === 2, 'recitation: both unchecked ayahs remain available')
    check(await review.locator('.dash-progress-modal__ayah').first().evaluate(e => getComputedStyle(e).borderTopStyle === 'none'), 'recitation: compact teacher-style result rows')
    await page.screenshot({ path: path.join(out, 'recitation-result-1440.png') })
    await page.keyboard.press('Escape')
    await review.waitFor({ state: 'hidden' })
    await page.goto(`${base}/dashboard?tab=progress&progress_section=progress-feedback`)
    await page.locator('#studentWorkspace.student-ui').waitFor()
    await page.waitForFunction(() => document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy?.progressSnapshot, null, { timeout: 60000 })
    await page.evaluate(() => {
      const vm = document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy
      vm.progressSnapshot = { ...vm.progressSnapshot, feedback: [{ id: 'qa-note', teacher_name: 'Teacher QA', label: 'Al-Fatihah · 1–7', body: 'A clear note about this assignment.', at: '2026-12-20T12:00:00Z' }] }
    })
    const note = page.locator('#progress-feedback .teacher-mini-list li').last()
    check(await note.innerText().then(v => v.includes('Teacher QA') && v.includes('A clear note')), 'teacher note remains readable')
    const noteLayout = await note.evaluate(e => ({ display: getComputedStyle(e).display, padding: getComputedStyle(e).paddingTop }))
    check(noteLayout.display === 'flex' && parseFloat(noteLayout.padding) >= 10, 'teacher notes use spaced rows')
    await page.screenshot({ path: path.join(out, 'notes-populated-1440.png'), fullPage: true })
    await page.evaluate(() => { document.querySelector('user-dashboard')._vnode.component.subTree.component.proxy.learningSection = 'history' })
    await page.locator('#tab-progress-assignments').click()
    await page.locator('#progress-assignments .student-progress__assignment-content > button').click()
    await page.locator('#dash-my-learning').waitFor()
    check(await page.locator('#dash-my-learning').isVisible(), 'Assignments opens Homework even after viewing activity history')
    for (const width of [1024, 1440, 1920]) {
      await page.setViewportSize({ width, height: 900 })
      const result = await page.locator('.teacher-table--homework:visible').first().evaluate(table => {
        const cells = [...table.querySelectorAll('tbody tr:first-child td')].map(e => e.getBoundingClientRect().width)
        return { width: table.getBoundingClientRect().width, cells, parent: table.closest('.teacher-dashboard__main').getBoundingClientRect().width }
      })
      check(result.width > result.parent * .85, `homework/${width}: table fills available workspace`)
      check(result.cells[1] >= 160, `homework/${width}: assignment column has readable width`)
      check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `homework/${width}: no page overflow`)
      if (width === 1440) await page.screenshot({ path: path.join(out, 'assignments-1440.png'), fullPage: true })
    }
  } finally {
    await browser.close()
    fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify({ checks, errors }, null, 2))
    console.log(JSON.stringify({ checks: checks.length, errors }, null, 2))
  }
  assert.deepEqual(errors, [])
}
main().catch(e => { console.error(e); process.exitCode = 1 })
