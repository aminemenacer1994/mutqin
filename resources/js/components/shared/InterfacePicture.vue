<template>
  <picture v-if="webpSrcset" class="interface-picture">
    <source type="image/webp" :srcset="webpSrcset" :sizes="sizes">
    <img v-bind="$attrs" class="interface-picture__img" :src="src" :sizes="sizes">
  </picture>
  <img
    v-else
    v-bind="$attrs"
    class="interface-picture interface-picture__img"
    :src="src"
  >
</template>

<script>
export default {
  name: 'InterfacePicture',
  inheritAttrs: false,
  props: {
    src: { type: String, required: true },
    webpSrcset: { type: String, default: '' },
    sizes: { type: String, default: '90vw' },
  },
}
</script>