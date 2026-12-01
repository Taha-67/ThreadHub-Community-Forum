const svgNS = 'http://www.w3.org/2000/svg';

function desktopRoutes(width, height, intro, panel, footer) {
  const left = Math.round(intro.left - 24);
  const middle = Math.round((intro.right + panel.left) / 2);
  const right = Math.round(panel.right + 24);
  const top = Math.round(intro.top - 28);
  const bottom = Math.min(height - 18, Math.round((footer?.bottom ?? panel.bottom) + 24));
  const leftTop = Math.max(32, top - 72);
  const leftBottom = Math.min(height - 20, top + (height - top) * 0.7);
  const center = Math.round((top + bottom) / 2);
  const leftFork = Math.round(left * 0.42);
  const upperFork = Math.round(middle * 0.59);
  const lowerFork = Math.round(middle + (right - middle) * 0.62);
  const rightFork = Math.round(right + (width - right) * 0.47);
  const underIntro = Math.round(intro.bottom + 25);
  return {
    routes: [
      `M0 ${leftBottom}H${left-20}q20 0 20-20V${top+20}q0-20 20-20H${middle-20}q20 0 20-20V0`,
      `M${middle} ${top-20}V${bottom-20}q0 20 20 20H${right-20}q20 0 20-20V${leftTop+20}q0-20 20-20H${width}`,
      `M${left} ${center}H${leftFork+16}q-16 0-16-16V${leftTop+16}q0-16-16-16H0`,
      `M${leftFork} ${leftTop+25}H${upperFork-18}q18 0 18-18V0`,
      `M${upperFork} ${top}v-20q0-16-16-16h-38`,
      `M${left} ${leftBottom-20}v34q0 18 18 18h${Math.max(30, (middle-left)*0.45)}q18 0 18 18V${height}`,
      `M${middle} ${center}h${Math.min(16, (panel.left-middle)/2)}q10 0 10 10v38`,
      `M${right} ${center-30}H${rightFork-16}q16 0 16 16v46q0 16 16 16H${width}`,
      `M${lowerFork} ${bottom}v20q0 16-16 16h-52q-16 0-16 16V${height}`,
      `M${right} ${bottom-20}v29q0 16 16 16H${width}`,
      `M${rightFork} ${leftTop}v-16q0-15-15-15h-18q-15 0-15-15V0`,
      `M${leftFork} ${center-16}v33q0 16-16 16H0`,
      `M${middle} ${leftTop}H${Math.round((middle+right)/2)-20}q20 0 20-20V0`,
      `M${rightFork} ${center+32}v32q0 16 16 16H${width}`,
      `M${left} ${underIntro}H${Math.round(intro.left + intro.width * 0.62)}q18 0 18 18v37q0 16 16 16h42`,
    ],
    nodes: [[left, center], [leftFork, leftTop+25], [upperFork, top],
      [middle, leftTop], [middle, top-20], [middle, center], [left, leftBottom-20],
      [lowerFork, bottom], [right, bottom-20], [right, center-30], [rightFork, leftTop],
      [rightFork, center+32], [leftFork, center-16], [left, underIntro]],
  };
}

function mobileRoutes(width, height, intro, panel, footer, scrollable) {
  const left = 5;
  const right = width - 6;
  const top = Math.max(12, Math.round(intro.top - 23));
  const gap = Math.round((intro.bottom + panel.top) / 2);
  const lower = Math.round((footer?.bottom ?? panel.bottom) + 23);
  const acrossGap = !scrollable && panel.top - intro.bottom >= 38;
  const acrossBottom = !scrollable && lower < height - 20;
  const a = Math.round(width * 0.28);
  const b = Math.round(width * 0.73);
  const middle = Math.round(width * 0.45);
  const turn = Math.max(2, Math.min(14, Math.floor((panel.top - intro.bottom) / 2) - 18));
  const routes = [
    `M0 ${gap-26}q5 0 5-12V${top+12}q0-12 12-12H${a-12}q12 0 12-12V0`,
    `M${a-18} ${top}H${b-12}q12 0 12-12V0`,
    `M${b} 12q0-7 7-7H${right-12}q12 0 12 12V${gap-18}q0 12 6 12`,
    `M${a-45} ${top}v-9q0-10-10-10H0`,
  ];
  const nodes = [[a-18, top], [b-12, top], [a-45, top], [b, 12]];

  if (acrossGap) {
    routes.push(
      `M${left} ${gap-38}v26q0 12 12 12H${middle+22}`,
      `M${right} ${gap-18}q0 18-18 18H${middle+22}q-${turn} 0-${turn} ${turn}`,
      `M${middle-28} ${gap}q0-${turn}-10-${turn}h-22`,
      `M${right-18} ${gap}q18 0 18 18v${Math.max(0, height-gap-32)}q0 14 6 14`,
      `M${left+12} ${gap}q-12 0-12 12v${Math.max(0, height-gap-26)}q0 14-5 14`,
    );
    nodes.push([left, gap-38], [right, gap-18], [middle-28, gap],
      [middle+22, gap], [right-18, gap], [left+12, gap]);
  } else {
    routes.push(
      `M${left} ${gap-38}V${height-58}q0 12-5 12`,
      `M${right} ${gap-18}V${height-28}q0 12 6 12`,
    );
  }

  if (acrossBottom && acrossGap) {
    routes.push(
      `M${left} ${lower-12}q0 12 12 12H${middle-16}q16 0 16 16V${height}`,
      `M${right} ${lower+2}q0 12-12 12H${middle+39}q-12 0-12 12V${height}`,
      `M${a} ${lower}v14q0 12-12 12H0`,
      `M${b} ${lower+14}v14q0 12 12 12H${width}`,
    );
    nodes.push([left, lower-12], [right, lower+2], [a, lower], [b, lower+14]);
  }
  return { routes, nodes };
}

export function observeLivingThread(scene, stage, intro, panel, footer) {
  const create = (tag, attrs = {}) => {
    const node = document.createElementNS(svgNS, tag);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
    return node;
  };
  const svg = create('svg', { class: 'th-auth-living-svg', preserveAspectRatio: 'xMidYMid slice' });
  const tracks = create('g');
  const pulses = create('g');
  const junctions = create('g');
  svg.append(tracks, pulses, junctions);
  scene.append(svg);

  function layout() {
    const { clientWidth: width, clientHeight: height } = scene;
    if (!width || !height) return;
    const introBox = intro.getBoundingClientRect();
    const panelBox = panel.getBoundingClientRect();
    const footerBox = footer?.getBoundingClientRect();
    const mobile = width <= 850;
    const scrollable = stage.scrollHeight > stage.clientHeight + 1;
    const { routes, nodes } = mobile
      ? mobileRoutes(width, height, introBox, panelBox, footerBox, scrollable)
      : desktopRoutes(width, height, introBox, panelBox, footerBox);
    // Match the former slice scale without cropping routed screen coordinates.
    const scale = mobile ? Math.max(width / 390, height / 844) : Math.max(width / 760, height / 450);
    svg.setAttribute('viewBox', `0 0 ${width/scale} ${height/scale}`);
    const transform = `scale(${1/scale})`;
    for (const group of [tracks, pulses, junctions]) group.setAttribute('transform', transform);
    routes.forEach((d, index) => {
      for (const [group, className] of [
        [tracks, index > 1 ? 'th-lt-track th-lt-branch' : 'th-lt-track'],
        [pulses, 'th-lt-pulse'],
      ]) {
        const path = group.children[index] ?? group.appendChild(create('path', { class: className, pathLength: 100 }));
        path.setAttribute('d', d);
        path.style.setProperty('stroke-width', (group === pulses ? 2.2 : index > 1 ? 1.15 : 1.5) * scale);
      }
    });
    nodes.forEach(([cx, cy], index) => {
      const dot = junctions.children[index] ?? junctions.appendChild(create('circle', { class: 'th-lt-node' }));
      dot.setAttribute('cx', cx);
      dot.setAttribute('cy', cy);
      dot.setAttribute('r', 2.5 * scale);
    });
    for (const [group, length] of [[tracks, routes.length], [pulses, routes.length], [junctions, nodes.length]]) {
      while (group.children.length > length) group.lastElementChild.remove();
    }
  }

  const observer = new ResizeObserver(layout);
  for (const element of [scene, intro, panel, footer]) {
    if (element) observer.observe(element);
  }
  layout();
  return () => observer.disconnect();
}
