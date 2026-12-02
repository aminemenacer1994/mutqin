import assert from 'node:assert/strict'
import {
  placeTooltipBubble,
  supportsFinePointerHover,
} from '../../resources/js/scripts/accessibility/accessibleTooltipPlacement.js'

const fakeTrigger = {
  getBoundingClientRect() {
    return { left: 100, top: 200, width: 24, height: 24, bottom: 224, right: 124 }
  },
}

const fakeTip = {
  getBoundingClientRect() {
    return { width: 120, height: 40 }
  },
  style: {},
}

const style = placeTooltipBubble(fakeTrigger, fakeTip, {})
assert.equal(typeof style.top, 'string')
assert.equal(typeof style.left, 'string')
assert.match(style.top, /^\d+px$/)
assert.match(style.left, /^\d+px$/)

assert.equal(typeof supportsFinePointerHover(), 'boolean')

import fs from 'node:fs'

const infoTip = fs.readFileSync(new URL('../../resources/js/components/shared/AccessibleInfoTip.vue', import.meta.url), 'utf8')
assert.match(infoTip, /AccessibleTooltip/)
assert.match(infoTip, /clickable/)
assert.match(infoTip, /mutqin-info-tip/)

const metricGrid = fs.readFileSync(new URL('../../resources/js/components/shared/WorkspaceMetricGrid.vue', import.meta.url), 'utf8')
assert.match(metricGrid, /AccessibleInfoTip/)
assert.match(metricGrid, /workspace-metric-grid__hint/)

console.log('accessible-tooltip.test.mjs: ok')