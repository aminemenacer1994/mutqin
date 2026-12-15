<template>
  <canvas ref="canvas" class="m20-wave" aria-hidden="true"></canvas>
</template>

<script>
import { onMounted, onUnmounted, ref } from 'vue';

export default {
  name: 'DottedWave',
  setup() {
    const canvas = ref(null);
    let raf = 0;
    let ro;
    let io;
    let visible = true;
    let start = 0;
    let dpr = 1;

    const prefersReduce = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const parseColor = (value, fallback) => {
      const raw = String(value || '').trim();
      const hex = raw.match(/^#([0-9a-f]{3,8})$/i);
      if (hex) {
        let h = hex[1];
        if (h.length === 3) h = `${h[0]}${h[0]}${h[1]}${h[1]}${h[2]}${h[2]}`;
        return [
          parseInt(h.slice(0, 2), 16),
          parseInt(h.slice(2, 4), 16),
          parseInt(h.slice(4, 6), 16),
        ];
      }
      const rgb = raw.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/i);
      if (rgb) return [Number(rgb[1]), Number(rgb[2]), Number(rgb[3])];
      return fallback;
    };

    const theme = (node) => {
      const styles = getComputedStyle(node.closest('.m20') || document.documentElement);
      return {
        near: parseColor(styles.getPropertyValue('--m20-wave-near'), [46, 122, 82]),
        far: parseColor(styles.getPropertyValue('--m20-wave-far'), [214, 108, 58]),
      };
    };

    const resize = () => {
      const el = canvas.value;
      if (!el) return;
      const rect = el.getBoundingClientRect();
      dpr = Math.min(2, window.devicePixelRatio || 1);
      el.width = Math.max(1, Math.round(rect.width * dpr));
      el.height = Math.max(1, Math.round(rect.height * dpr));
    };

    const heightAt = (x, z, time, amp) => {
      const envelope = 1 / (1 + x * 0.11);
      return (
        Math.sin(x * 0.68 + time * 0.62) * 0.7 * envelope
        + Math.sin(z * 1.48 + x * 0.3 + time * 0.34) * 0.18
        + Math.sin((x * 0.42) + (z * 0.9) + time * 0.22) * 0.12
      ) * amp;
    };

    const paint = (timeMs) => {
      const el = canvas.value;
      if (!el) return;
      const ctx = el.getContext('2d');
      if (!ctx) return;

      const w = el.width;
      const h = el.height;
      ctx.clearRect(0, 0, w, h);

      const reduce = prefersReduce();
      const elapsed = reduce ? 1800 : Math.max(0, timeMs - start);
      const intro = Math.min(1, elapsed / 1400);
      const introEase = 1 - (1 - intro) ** 3;
      const t = reduce ? 1.15 : elapsed / 1000;
      const amp = (0.18 + 0.82 * introEase) * 0.78;
      const { near, far } = theme(el);

      const cam = { x: -1.85, y: 1.28, z: 2.55 };
      const target = { x: 4.35, y: 0.34, z: 0.02 };
      let fx = target.x - cam.x;
      let fy = target.y - cam.y;
      let fz = target.z - cam.z;
      const fl = Math.hypot(fx, fy, fz) || 1;
      fx /= fl;
      fy /= fl;
      fz /= fl;
      let rx = -fz;
      let ry = 0;
      let rz = fx;
      const rl = Math.hypot(rx, ry, rz) || 1;
      rx /= rl;
      ry /= rl;
      rz /= rl;
      const ux = ry * fz - rz * fy;
      const uy = rz * fx - rx * fz;
      const uz = rx * fy - ry * fx;
      const fov = 1.48;

      const cols = Math.round(Math.min(176, Math.max(96, w / (7.2 * dpr))));
      const rows = Math.round(Math.min(68, Math.max(38, h / (12.5 * dpr))));

      for (let iz = 0; iz < rows; iz += 1) {
        for (let ix = 0; ix < cols; ix += 1) {
          const u = ix / (cols - 1);
          const v = iz / (rows - 1);
          const x = u * 9.4;
          const z = (v - 0.5) * 3.4;
          const y = heightAt(x, z, t, amp);
          const dx = x - cam.x;
          const dy = y - cam.y;
          const dz = z - cam.z;
          const cz = dx * fx + dy * fy + dz * fz;
          if (cz < 0.12) continue;
          const cx = dx * rx + dy * ry + dz * rz;
          const cy = dx * ux + dy * uy + dz * uz;
          const scale = fov / cz;
          const sx = w * 0.5 + cx * scale * w * 0.44;
          const sy = h * 0.48 - cy * scale * h * 0.56;
          if (sx < -8 || sy < -8 || sx > w + 8 || sy > h + 8) continue;

          const appear = Math.min(1, introEase * 1.55 - u * 0.62);
          if (appear <= 0) continue;

          const dyx = heightAt(x + 0.22, z, t, amp) - y;
          const dyz = heightAt(x, z + 0.22, t, amp) - y;
          const lit = 0.5 + 0.5 * Math.tanh((-dyx * 3.4) + 0.55 - dyz * 0.8);
          const depth = Math.min(1, Math.max(0, (cz - 1.05) / 7.2));
          const mix = Math.min(1, Math.max(0, (1 - lit) * 0.72 + depth * 0.38));
          const r = near[0] + (far[0] - near[0]) * mix;
          const g = near[1] + (far[1] - near[1]) * mix;
          const b = near[2] + (far[2] - near[2]) * mix;
          const alpha = (0.38 + (1 - depth) * 0.58) * appear * (0.62 + lit * 0.38);
          const radius = Math.max(0.65 * dpr, (2.35 - depth * 1.4) * (w / 1280) * 1.28);

          ctx.beginPath();
          ctx.fillStyle = `rgba(${r | 0},${g | 0},${b | 0},${alpha.toFixed(3)})`;
          ctx.arc(sx, sy, radius, 0, Math.PI * 2);
          ctx.fill();
        }
      }
    };

    const loop = (now) => {
      if (!canvas.value) return;
      if (visible) paint(now);
      if (!prefersReduce() && visible) raf = window.requestAnimationFrame(loop);
    };

    const kick = () => {
      window.cancelAnimationFrame(raf);
      start = performance.now() - (prefersReduce() ? 1800 : 0);
      resize();
      if (prefersReduce()) {
        paint(start + 1800);
        return;
      }
      raf = window.requestAnimationFrame(loop);
    };

    onMounted(() => {
      const el = canvas.value;
      if (!el) return;
      ro = new ResizeObserver(() => {
        resize();
        if (prefersReduce()) paint(start + 1800);
      });
      ro.observe(el);
      io = new IntersectionObserver((entries) => {
        const next = entries.some((entry) => entry.isIntersecting);
        const resume = next && !visible;
        visible = next;
        if (resume && !prefersReduce()) raf = window.requestAnimationFrame(loop);
      }, { threshold: 0.04 });
      io.observe(el);
      kick();
    });

    onUnmounted(() => {
      window.cancelAnimationFrame(raf);
      ro?.disconnect();
      io?.disconnect();
    });

    return { canvas };
  },
};
</script>
