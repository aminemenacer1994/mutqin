/** Responsive WebP srcset for static marketing/onboarding rasters (see mutqin:optimize-interface-images). */
export const INTERFACE_IMAGE_WIDTHS = Object.freeze([400, 800, 1200])

export function interfaceWebpSrcset(publicPath, widths = INTERFACE_IMAGE_WIDTHS) {
  const raw = String(publicPath || '').trim()
  const match = raw.match(/^(.+)\.(jpe?g|png)$/i)
  if (!match) {
    return ''
  }

  const base = match[1]
  return widths.map((w) => `${base}-${w}w.webp ${w}w`).join(', ')
}

export function interfacePictureFields(publicPath, sizes, widths = INTERFACE_IMAGE_WIDTHS) {
  const src = String(publicPath || '').trim()
  const webpSrcset = interfaceWebpSrcset(src, widths)

  return {
    src,
    webpSrcset,
    sizes: sizes || '90vw',
    usePicture: webpSrcset !== '',
  }
}