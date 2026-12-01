// Procedural 3D Conversation-Network Canvas for ThreadHub Authentication
// Uses real WebGL perspective projection, satin-graphite + wine-red Fresnel studio shading,
// shared animation clock, eased mode camera cues (login / signup / forgot / reset),
// capped pixel ratio, offscreen pause, reduced-motion static pose, and 2D projected fallback.

const MODE_CUES = {
  login: { yaw: 0.35, pitch: 0.18, spread: 1.0, pulseSpeed: 1.0 },
  signup: { yaw: -0.55, pitch: 0.32, spread: 1.18, pulseSpeed: 1.35 },
  forgot: { yaw: 0.95, pitch: -0.22, spread: 0.88, pulseSpeed: 0.75 },
  reset: { yaw: -0.15, pitch: -0.28, spread: 1.06, pulseSpeed: 1.15 },
};

const NODES_3D = [
  { x: -0.95, y: 0.58, z: 0.28, r: 0.145, accent: 0.95 },
  { x: 0.12, y: 0.08, z: 0.42, r: 0.175, accent: 1.0 },
  { x: 1.02, y: 0.52, z: -0.24, r: 0.125, accent: 0.65 },
  { x: 0.88, y: -0.62, z: 0.16, r: 0.155, accent: 0.88 },
  { x: -0.78, y: -0.56, z: -0.35, r: 0.12, accent: 0.55 },
  { x: -0.12, y: -0.78, z: 0.25, r: 0.11, accent: 0.72 },
  { x: 0.32, y: 0.82, z: -0.18, r: 0.105, accent: 0.62 },
];

const EDGES_3D = [
  [0, 1],
  [1, 2],
  [1, 3],
  [0, 4],
  [4, 5],
  [5, 3],
  [0, 6],
  [6, 2],
  [1, 5],
];

function createIcoSphere(subdivisions = 1) {
  const t = (1 + Math.sqrt(5)) / 2;
  const rawVerts = [
    [-1, t, 0], [1, t, 0], [-1, -t, 0], [1, -t, 0],
    [0, -1, t], [0, 1, t], [0, -1, -t], [0, 1, -t],
    [t, 0, -1], [t, 0, 1], [-t, 0, -1], [-t, 0, 1],
  ].map((v) => {
    const len = Math.hypot(v[0], v[1], v[2]);
    return [v[0] / len, v[1] / len, v[2] / len];
  });

  let faces = [
    [0, 11, 5], [0, 5, 1], [0, 1, 7], [0, 7, 10], [0, 10, 11],
    [1, 5, 9], [5, 11, 4], [11, 10, 2], [10, 7, 6], [7, 1, 8],
    [3, 9, 4], [3, 4, 2], [3, 2, 6], [3, 6, 8], [3, 8, 9],
    [4, 9, 5], [2, 4, 11], [6, 2, 10], [8, 6, 7], [9, 8, 1],
  ];

  const midCache = new Map();
  const getMid = (i1, i2) => {
    const key = i1 < i2 ? `${i1}:${i2}` : `${i2}:${i1}`;
    if (midCache.has(key)) return midCache.get(key);
    const v1 = rawVerts[i1];
    const v2 = rawVerts[i2];
    const mx = (v1[0] + v2[0]) * 0.5;
    const my = (v1[1] + v2[1]) * 0.5;
    const mz = (v1[2] + v2[2]) * 0.5;
    const len = Math.hypot(mx, my, mz);
    const idx = rawVerts.push([mx / len, my / len, mz / len]) - 1;
    midCache.set(key, idx);
    return idx;
  };

  for (let s = 0; s < subdivisions; s++) {
    const next = [];
    for (const [a, b, c] of faces) {
      const ab = getMid(a, b);
      const bc = getMid(b, c);
      const ca = getMid(c, a);
      next.push([a, ab, ca], [b, bc, ab], [c, ca, bc], [ab, bc, ca]);
    }
    faces = next;
  }

  const positions = [];
  const normals = [];
  for (const [a, b, c] of faces) {
    for (const idx of [a, b, c]) {
      const v = rawVerts[idx];
      positions.push(v[0], v[1], v[2]);
      normals.push(v[0], v[1], v[2]);
    }
  }
  return { positions: new Float32Array(positions), normals: new Float32Array(normals), count: positions.length / 3 };
}

function mat4Perspective(fovRad, aspect, near, far) {
  const f = 1.0 / Math.tan(fovRad / 2);
  const nf = 1 / (near - far);
  return new Float32Array([
    f / aspect, 0, 0, 0,
    0, f, 0, 0,
    0, 0, (far + near) * nf, -1,
    0, 0, 2 * far * near * nf, 0,
  ]);
}

function rotatePoint(p, yaw, pitch) {
  const cy = Math.cos(yaw);
  const sy = Math.sin(yaw);
  const cp = Math.cos(pitch);
  const sp = Math.sin(pitch);
  const x1 = p.x * cy - p.z * sy;
  const z1 = p.x * sy + p.z * cy;
  const y2 = p.y * cp - z1 * sp;
  const z2 = p.y * sp + z1 * cp;
  return { x: x1, y: y2, z: z2 };
}

export function mountAuthNetwork3D(canvas, { initialMode = 'login' } = {}) {
  if (!canvas) return { setMode: () => {}, destroy: () => {} };

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let currentMode = MODE_CUES[initialMode] ? initialMode : 'login';
  let targetYaw = MODE_CUES[currentMode].yaw;
  let targetPitch = MODE_CUES[currentMode].pitch;
  let targetSpread = MODE_CUES[currentMode].spread;

  let yaw = targetYaw;
  let pitch = targetPitch;
  let spread = targetSpread;
  let ptrX = 0;
  let ptrY = 0;
  let clock = 0;
  let lastTs = performance.now();
  let rafId = null;
  let destroyed = false;

  const onPointerMove = (e) => {
    if (reducedMotion) return;
    const r = canvas.getBoundingClientRect();
    if (!r.width || !r.height) return;
    ptrX = ((e.clientX - r.left) / r.width - 0.5) * 0.65;
    ptrY = ((e.clientY - r.top) / r.height - 0.5) * 0.48;
  };
  canvas.parentElement?.addEventListener('pointermove', onPointerMove);

  const gl = canvas.getContext('webgl', { alpha: true, antialias: true, powerPreference: 'high-performance' });

  // Resize helper capping pixelRatio at 1.75 per 3D guide p.11
  const syncSize = () => {
    const rect = canvas.getBoundingClientRect();
    if (!rect.width || !rect.height) return false;
    const dpr = Math.min(window.devicePixelRatio || 1, 1.75);
    const w = Math.max(1, Math.round(rect.width * dpr));
    const h = Math.max(1, Math.round(rect.height * dpr));
    if (canvas.width !== w || canvas.height !== h) {
      canvas.width = w;
      canvas.height = h;
    }
    return true;
  };

  let drawFrame = null;

  if (gl) {
    const compile = (type, src) => {
      const sh = gl.createShader(type);
      gl.shaderSource(sh, src);
      gl.compileShader(sh);
      return gl.getShaderParameter(sh, gl.COMPILE_STATUS) ? sh : null;
    };

    const vsNode = compile(
      gl.VERTEX_SHADER,
      `attribute vec3 aPos;
       attribute vec3 aNorm;
       uniform mat4 uProj;
       uniform vec3 uOffset;
       uniform float uScale;
       varying vec3 vNorm;
       varying vec3 vViewPos;
       void main() {
         vec3 world = aPos * uScale + uOffset;
         vNorm = normalize(aNorm);
         vViewPos = world;
         gl_Position = uProj * vec4(world, 1.0);
       }`
    );

    const fsNode = compile(
      gl.FRAGMENT_SHADER,
      `precision mediump float;
       uniform float uAccent;
       uniform vec3 uLightDir;
       varying vec3 vNorm;
       varying vec3 vViewPos;
       void main() {
         vec3 N = normalize(vNorm);
         vec3 V = normalize(-vViewPos);
         vec3 L = normalize(uLightDir);
         vec3 H = normalize(L + V);
         float diff = max(dot(N, L), 0.0);
         float spec = pow(max(dot(N, H), 0.0), 34.0);
         float fresnel = pow(1.0 - max(dot(N, V), 0.0), 2.8);
         vec3 graphite = vec3(0.08, 0.06, 0.07);
         vec3 wine = vec3(0.62, 0.14, 0.24) * uAccent;
         vec3 rim = vec3(0.92, 0.56, 0.64) * fresnel * (0.45 + 0.55 * uAccent);
         vec3 col = graphite + wine * (0.28 + diff * 0.72) + vec3(0.96, 0.86, 0.89) * spec * 0.65 + rim;
         gl_FragColor = vec4(col, 1.0);
       }`
    );

    const vsLine = compile(
      gl.VERTEX_SHADER,
      `attribute vec3 aPos;
       attribute float aMix;
       uniform mat4 uProj;
       varying float vMix;
       void main() {
         vMix = aMix;
         gl_Position = uProj * vec4(aPos, 1.0);
       }`
    );

    const fsLine = compile(
      gl.FRAGMENT_SHADER,
      `precision mediump float;
       uniform float uPulse;
       varying float vMix;
       void main() {
         float wave = 0.5 + 0.5 * sin(vMix * 6.2831 - uPulse);
         vec3 base = vec3(0.32, 0.10, 0.15);
         vec3 glow = vec3(0.86, 0.36, 0.47);
         vec3 col = mix(base, glow, wave * 0.68);
         gl_FragColor = vec4(col, 0.75);
       }`
    );

    if (vsNode && fsNode && vsLine && fsLine) {
      const nodeProg = gl.createProgram();
      gl.attachShader(nodeProg, vsNode);
      gl.attachShader(nodeProg, fsNode);
      gl.linkProgram(nodeProg);

      const lineProg = gl.createProgram();
      gl.attachShader(lineProg, vsLine);
      gl.attachShader(lineProg, fsLine);
      gl.linkProgram(lineProg);

      const sphere = createIcoSphere(2);
      const posBuf = gl.createBuffer();
      gl.bindBuffer(gl.ARRAY_BUFFER, posBuf);
      gl.bufferData(gl.ARRAY_BUFFER, sphere.positions, gl.STATIC_DRAW);

      const normBuf = gl.createBuffer();
      gl.bindBuffer(gl.ARRAY_BUFFER, normBuf);
      gl.bufferData(gl.ARRAY_BUFFER, sphere.normals, gl.STATIC_DRAW);

      const linePosBuf = gl.createBuffer();
      const lineMixBuf = gl.createBuffer();

      gl.enable(gl.DEPTH_TEST);
      gl.enable(gl.BLEND);
      gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);

      drawFrame = () => {
        if (!syncSize()) return;
        gl.viewport(0, 0, canvas.width, canvas.height);
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);

        const proj = mat4Perspective(0.74, canvas.width / canvas.height, 0.1, 20.0);
        const effYaw = yaw + ptrX;
        const effPitch = pitch + ptrY;

        const worldNodes = NODES_3D.map((n, i) => {
          const drift = reducedMotion ? 0 : Math.sin(clock * 1.1 + i * 0.9) * 0.035;
          const rotated = rotatePoint(
            { x: n.x * spread, y: (n.y + drift) * spread, z: n.z * spread },
            effYaw,
            effPitch
          );
          return { x: rotated.x, y: rotated.y, z: rotated.z - 3.35, r: n.r, accent: n.accent };
        });

        // Draw curved spline connections in 3D space
        const lineVerts = [];
        const lineMix = [];
        const steps = 16;
        for (const [ia, ib] of EDGES_3D) {
          const a = worldNodes[ia];
          const b = worldNodes[ib];
          const midX = (a.x + b.x) * 0.5;
          const midY = (a.y + b.y) * 0.5 + 0.16;
          const midZ = (a.z + b.z) * 0.5 + 0.14;
          for (let s = 0; s < steps; s++) {
            const t0 = s / steps;
            const t1 = (s + 1) / steps;
            const evalBez = (t) => {
              const u = 1 - t;
              return [
                u * u * a.x + 2 * u * t * midX + t * t * b.x,
                u * u * a.y + 2 * u * t * midY + t * t * b.y,
                u * u * a.z + 2 * u * t * midZ + t * t * b.z,
              ];
            };
            const p0 = evalBez(t0);
            const p1 = evalBez(t1);
            lineVerts.push(p0[0], p0[1], p0[2], p1[0], p1[1], p1[2]);
            lineMix.push(t0, t1);
          }
        }

        gl.useProgram(lineProg);
        gl.uniformMatrix4fv(gl.getUniformLocation(lineProg, 'uProj'), false, proj);
        gl.uniform1f(gl.getUniformLocation(lineProg, 'uPulse'), clock * 2.2);

        const lPosLoc = gl.getAttribLocation(lineProg, 'aPos');
        gl.bindBuffer(gl.ARRAY_BUFFER, linePosBuf);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(lineVerts), gl.DYNAMIC_DRAW);
        gl.enableVertexAttribArray(lPosLoc);
        gl.vertexAttribPointer(lPosLoc, 3, gl.FLOAT, false, 0, 0);

        const lMixLoc = gl.getAttribLocation(lineProg, 'aMix');
        gl.bindBuffer(gl.ARRAY_BUFFER, lineMixBuf);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(lineMix), gl.DYNAMIC_DRAW);
        gl.enableVertexAttribArray(lMixLoc);
        gl.vertexAttribPointer(lMixLoc, 1, gl.FLOAT, false, 0, 0);
        gl.drawArrays(gl.LINES, 0, lineVerts.length / 3);

        // Draw studio-lit 3D nodes
        gl.useProgram(nodeProg);
        gl.uniformMatrix4fv(gl.getUniformLocation(nodeProg, 'uProj'), false, proj);
        gl.uniform3f(gl.getUniformLocation(nodeProg, 'uLightDir'), -0.6 + ptrX * 0.9, 0.75 - ptrY * 0.7, 0.85);

        const nPosLoc = gl.getAttribLocation(nodeProg, 'aPos');
        gl.bindBuffer(gl.ARRAY_BUFFER, posBuf);
        gl.enableVertexAttribArray(nPosLoc);
        gl.vertexAttribPointer(nPosLoc, 3, gl.FLOAT, false, 0, 0);

        const nNormLoc = gl.getAttribLocation(nodeProg, 'aNorm');
        gl.bindBuffer(gl.ARRAY_BUFFER, normBuf);
        gl.enableVertexAttribArray(nNormLoc);
        gl.vertexAttribPointer(nNormLoc, 3, gl.FLOAT, false, 0, 0);

        const uOff = gl.getUniformLocation(nodeProg, 'uOffset');
        const uScale = gl.getUniformLocation(nodeProg, 'uScale');
        const uAcc = gl.getUniformLocation(nodeProg, 'uAccent');

        for (const wn of worldNodes) {
          gl.uniform3f(uOff, wn.x, wn.y, wn.z);
          gl.uniform1f(uScale, wn.r);
          gl.uniform1f(uAcc, wn.accent);
          gl.drawArrays(gl.TRIANGLES, 0, sphere.count);
        }
      };
    }
  }

  // Graceful 2D Canvas 3D-projected fallback if WebGL is unavailable
  if (!drawFrame) {
    const ctx = canvas.getContext('2d');
    drawFrame = () => {
      if (!ctx || !syncSize()) return;
      const w = canvas.width;
      const h = canvas.height;
      ctx.clearRect(0, 0, w, h);
      const effYaw = yaw + ptrX;
      const effPitch = pitch + ptrY;
      const projNodes = NODES_3D.map((n, i) => {
        const drift = reducedMotion ? 0 : Math.sin(clock * 1.1 + i) * 0.03;
        const r = rotatePoint({ x: n.x * spread, y: (n.y + drift) * spread, z: n.z * spread }, effYaw, effPitch);
        const z = r.z - 3.4;
        const scale = (h * 0.72) / -z;
        return { sx: w * 0.5 + r.x * scale, sy: h * 0.5 - r.y * scale, sr: n.r * scale, z, accent: n.accent };
      });
      ctx.lineWidth = 1.6;
      for (const [ia, ib] of EDGES_3D) {
        const a = projNodes[ia];
        const b = projNodes[ib];
        ctx.strokeStyle = 'rgba(182, 54, 78, 0.48)';
        ctx.beginPath();
        ctx.moveTo(a.sx, a.sy);
        ctx.quadraticCurveTo((a.sx + b.sx) * 0.5, (a.sy + b.sy) * 0.5 - 18, b.sx, b.sy);
        ctx.stroke();
      }
      projNodes.sort((a, b) => a.z - b.z).forEach((pn) => {
        const g = ctx.createRadialGradient(pn.sx - pn.sr * 0.3, pn.sy - pn.sr * 0.3, pn.sr * 0.15, pn.sx, pn.sy, pn.sr);
        g.addColorStop(0, '#f3cad2');
        g.addColorStop(0.55, '#8e1f36');
        g.addColorStop(1, '#180b0f');
        ctx.fillStyle = g;
        ctx.beginPath();
        ctx.arc(pn.sx, pn.sy, pn.sr, 0, Math.PI * 2);
        ctx.fill();
      });
    };
  }

  const tick = (now) => {
    if (destroyed) return;
    if (document.hidden || !canvas.isConnected) {
      rafId = null;
      return;
    }
    const dt = Math.min(0.05, (now - lastTs) / 1000);
    lastTs = now;
    const cue = MODE_CUES[currentMode] || MODE_CUES.login;
    clock += dt * cue.pulseSpeed;
    yaw += (targetYaw + (reducedMotion ? 0 : Math.sin(clock * 0.35) * 0.16) - yaw) * 0.08;
    pitch += (targetPitch - pitch) * 0.08;
    spread += (targetSpread - spread) * 0.08;
    drawFrame();
    if (!reducedMotion) {
      rafId = requestAnimationFrame(tick);
    }
  };

  const onVis = () => {
    if (!document.hidden && !reducedMotion && !rafId && !destroyed && canvas.isConnected) {
      lastTs = performance.now();
      rafId = requestAnimationFrame(tick);
    }
  };
  document.addEventListener('visibilitychange', onVis);

  drawFrame();
  if (!reducedMotion) {
    rafId = requestAnimationFrame(tick);
  }

  return {
    setMode(mode) {
      if (!MODE_CUES[mode]) return;
      currentMode = mode;
      targetYaw = MODE_CUES[mode].yaw;
      targetPitch = MODE_CUES[mode].pitch;
      targetSpread = MODE_CUES[mode].spread;
      if (reducedMotion) {
        yaw = targetYaw;
        pitch = targetPitch;
        spread = targetSpread;
        drawFrame();
      }
    },
    destroy() {
      destroyed = true;
      if (rafId) cancelAnimationFrame(rafId);
      document.removeEventListener('visibilitychange', onVis);
      canvas.parentElement?.removeEventListener('pointermove', onPointerMove);
    },
  };
}
