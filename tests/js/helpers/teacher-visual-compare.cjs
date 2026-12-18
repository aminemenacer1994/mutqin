const assert = require('node:assert/strict')

module.exports = async function compareTeacherScreenshot(page, before, after, label) {
  if (before.equals(after)) return
  const diff = await page.evaluate(async ([a, b]) => {
    async function pixels(encoded) {
      const bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob(encoded), c => c.charCodeAt(0))], { type: 'image/png' }))
      const canvas = new OffscreenCanvas(bitmap.width, bitmap.height)
      const ctx = canvas.getContext('2d')
      ctx.drawImage(bitmap, 0, 0)
      return { width: bitmap.width, height: bitmap.height, data: ctx.getImageData(0, 0, bitmap.width, bitmap.height).data }
    }
    const [x, y] = await Promise.all([pixels(a), pixels(b)])
    if (x.width !== y.width || x.height !== y.height) return { dimensions: false }
    let changed = 0, significant = 0, maxDelta = 0
    for (let i = 0; i < x.data.length; i += 4) {
      let delta = 0
      for (let c = 0; c < 4; c++) delta = Math.max(delta, Math.abs(x.data[i + c] - y.data[i + c]))
      if (delta) changed++
      if (delta > 2) significant++
      maxDelta = Math.max(maxDelta, delta)
    }
    return { dimensions: true, changed, significant, maxDelta, total: x.width * x.height }
  }, [before.toString('base64'), after.toString('base64')])
  // Chromium can round gradient edges / antialiasing differently across runs.
  // A hover background, text reflow, or one-pixel displacement fails this gate.
  const rasterOnly = diff.significant <= 2 && diff.maxDelta <= 16 && diff.changed <= Math.ceil(diff.total * 0.0001) + 2
  assert.ok(diff.dimensions && rasterOnly, `${label}: ${JSON.stringify(diff)}`)
  console.log(`Raster rounding: ${label} ${JSON.stringify(diff)}`)
}
