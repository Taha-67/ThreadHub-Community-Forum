const svgNS = 'http://www.w3.org/2000/svg';

function desktopRoutes(width, height, intro, panel) {
  // Trace the wide reference in its 1536 × 864 coordinate space.
  const x = value => value * width / 1536;
  const y = value => value * height / 864;
  const contentTop = Math.min(intro.top, panel.top);
  const upperCenter = Math.min(y(159), contentTop - 18);
  const upperLeft = Math.min(y(257), intro.top - 18);
  const leftShoulder = upperLeft - y(44);
  const leftEntry = Math.min(y(76), leftShoulder - y(40));
  const upperRight = Math.min(y(213), panel.top - 18);
  const rightEntry = Math.min(y(76), upperRight - y(40));
  const nearPanel = panel.left + 1;
  const middle = Math.min(nearPanel - x(42), Math.max(x(780), intro.right + 15));
  const right = Math.max(x(1449), panel.right + 10);
  const rightBend = Math.min(x(28), (width - right) / 2);
  const rightExit = Math.min(y(595), panel.bottom - 24);
  const middleExit = Math.min(y(535), panel.bottom - 24);
  const lowerFork = Math.min(x(1237), panel.right - 16);
  const lowerRight = Math.max(y(734), panel.bottom + y(24));

  return {
    routes: [
      `M${x(318)} 0 V${upperCenter-y(84)} q0 ${y(26)} ${x(32)} ${y(26)} H${x(480)}
       Q${x(509)} ${upperCenter-y(58)} ${x(512)} ${upperCenter-y(26)}
       Q${x(515)} ${upperCenter} ${x(545)} ${upperCenter} H${x(992)}
       Q${x(1024)} ${upperCenter} ${x(1027)} ${upperCenter-y(26)}
       Q${x(1030)} ${upperCenter-y(58)} ${x(1058)} ${upperCenter-y(58)} H${x(1189)}
       Q${x(1221)} ${upperCenter-y(58)} ${x(1221)} ${upperCenter-y(84)} V0`,
      `M0 ${leftEntry} H${x(111)} Q${x(146)} ${leftEntry} ${x(146)} ${leftEntry+y(34)} V${leftShoulder-y(28)}
       Q${x(146)} ${leftShoulder} ${x(175)} ${leftShoulder} H${x(359)}
       Q${x(386)} ${leftShoulder} ${x(391)} ${leftShoulder+y(22)}
       Q${x(396)} ${upperLeft} ${x(419)} ${upperLeft} H${middle-x(39)}
       Q${middle} ${upperLeft} ${middle} ${upperLeft+y(41)} V${y(367)}
       Q${middle} ${y(402)} ${middle+x(34)} ${y(402)} H${nearPanel}`,
      `M${width} ${rightEntry} H${x(1427)} Q${x(1388)} ${rightEntry} ${x(1388)} ${rightEntry+y(35)} V${upperRight-y(32)}
       Q${x(1388)} ${upperRight} ${x(1356)} ${upperRight} H${x(1194)}
       Q${x(1167)} ${upperRight} ${x(1158)} ${panel.top+1}`,
      `M0 ${y(793)} H${x(125)} Q${x(153)} ${y(793)} ${x(156)} ${y(766)}
       Q${x(160)} ${y(734)} ${x(186)} ${y(734)} H${x(331)}
       Q${x(366)} ${y(734)} ${x(366)} ${y(698)} V${y(692)}
       Q${x(366)} ${y(654)} ${x(405)} ${y(654)} H${middle-x(38)}
       Q${middle} ${y(654)} ${middle} ${y(618)} V${middleExit+y(38)}
       Q${middle} ${middleExit} ${middle+x(37)} ${middleExit} H${nearPanel}`,
      `M0 ${y(302)} H${x(60)} Q${x(87)} ${y(302)} ${x(87)} ${y(330)} V${y(565)}
       Q${x(87)} ${y(592)} ${x(115)} ${y(592)} H${x(277)}
       Q${x(296)} ${y(592)} ${x(296)} ${y(609)} V${y(734)}`,
      `M${width} ${y(307)} H${right+rightBend} Q${right} ${y(307)} ${right} ${y(335)} V${rightExit-y(30)}
       Q${right} ${rightExit} ${right-rightBend} ${rightExit} H${panel.right-1}`,
      `M${lowerFork} ${panel.bottom-1} V${lowerRight-y(2)}
       Q${lowerFork} ${lowerRight} ${lowerFork+x(3)} ${lowerRight} H${x(1348)}
       Q${x(1381)} ${lowerRight} ${x(1382)} ${lowerRight+y(31)}
       Q${x(1383)} ${lowerRight+y(59)} ${x(1414)} ${lowerRight+y(59)} H${width}`,
      `M${x(304)} ${height} V${y(851)} Q${x(304)} ${y(813)} ${x(343)} ${y(813)} H${x(523)}
       Q${x(551)} ${y(813)} ${x(557)} ${y(787)} Q${x(563)} ${y(760)} ${x(591)} ${y(760)} H${x(949)}
       Q${x(977)} ${y(760)} ${x(983)} ${y(787)} Q${x(989)} ${y(813)} ${x(1016)} ${y(813)} H${x(1197)}
       Q${x(1235)} ${y(813)} ${x(1235)} ${y(851)} V${height}`,
    ],
    nodes: [
      [x(318), upperCenter-y(84)], [x(1221), upperCenter-y(84)], [x(111), leftEntry],
      [x(616), upperLeft], [x(896) < nearPanel ? x(896) : nearPanel-x(15), y(402)],
      [x(1427), rightEntry], [x(186), y(592)], [x(296), y(734)], [lowerFork, lowerRight-y(2)],
      [x(438), y(813)], [x(1107), y(813)],
    ],
  };
}

function mobileRoutes(width, height, intro, panel, contentBottom) {
  // Keep the four portrait routes and shift only the turns adjacent to content.
  const x = value => value * width / 941;
  const y = value => value * height / 1674;
  const left = Math.min(x(58), panel.left - 6);
  const leftJunction = left + x(19);
  const upperJoin = Math.min(y(207), intro.top - 12);
  const upperShoulder = upperJoin * 178 / 207;
  const upperRight = Math.max(x(904), width - 12);
  const upperRightY = Math.min(upperJoin * 0.59, 11);
  const innerRight = Math.max(x(860), intro.right + 9);
  const right = Math.max(x(902), panel.right + 6, innerRight + 10);
  const signature = Math.min(y(338), panel.top - y(154));
  const rightElbow = Math.min(y(620), panel.top - 12);
  const lowerJoin = Math.max(y(1508), contentBottom + 12);
  const lowerTurn = Math.min(y(79), lowerJoin - contentBottom - 5);
  const lowerShoulder = lowerJoin - lowerTurn;
  const leftElbow = Math.min(y(706), height * 0.45);
  const leftReturn = Math.max(y(1150), leftElbow + y(132));

  return {
    routes: [
      `M${x(215)} 0 V${upperShoulder*0.65}
       C${x(215)} ${upperShoulder*0.87} ${x(193)} ${upperShoulder} ${x(161)} ${upperShoulder} H${x(133)}
       C${x(111)} ${upperShoulder} ${leftJunction+x(17)} ${upperJoin-y(8)} ${leftJunction} ${upperJoin}
       C${left+x(8)} ${upperJoin+y(13)} ${left} ${upperJoin+y(33)} ${left} ${upperJoin+y(56)} V${leftElbow}
       Q${left} ${leftElbow+y(52)} 0 ${leftElbow+y(67)}`,
      `M${leftJunction} ${upperJoin} H${x(614)}
       Q${x(658)} ${upperJoin} ${x(669)} ${upperJoin*0.78}
       Q${x(680)} ${upperRightY} ${x(729)} ${upperRightY} H${upperRight-x(60)}
       Q${upperRight} ${upperRightY} ${upperRight} ${upperRightY/2} V0`,
      `M${width} ${signature} H${Math.min(width, innerRight+x(62))}
       C${Math.min(width, innerRight+x(28))} ${signature} ${innerRight} ${signature+y(28)} ${innerRight} ${signature+y(65)}
       V${rightElbow-y(36)}
       Q${innerRight} ${rightElbow-y(14)} ${innerRight+x(18)} ${rightElbow}
       Q${right} ${rightElbow+y(18)} ${right} ${rightElbow+y(54)}
       V${lowerShoulder-y(75)}
       Q${right} ${lowerShoulder} ${right-x(68)} ${lowerShoulder} H${x(811)}`,
      `M${x(811)} ${lowerShoulder} H${x(754)}
       Q${x(700)} ${lowerShoulder} ${x(680)} ${lowerJoin-lowerTurn*0.45}
       Q${x(663)} ${lowerJoin} ${x(614)} ${lowerJoin} H${left+x(76)}
       Q${left} ${lowerJoin} ${left} ${lowerJoin-y(70)} V${leftReturn+y(66)}
       Q${left} ${leftReturn+y(13)} 0 ${leftReturn}`,
    ],
    nodes: [
      [x(215), upperShoulder*0.65], [leftJunction, upperJoin],
      [innerRight, signature+y(65)], [x(811), lowerShoulder],
    ],
  };
}

export function observeLivingThread(scene, stage, shell, intro, panel) {
  const create = (tag, attrs = {}) => {
    const node = document.createElementNS(svgNS, tag);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
    return node;
  };
  const svg = create('svg', { class: 'th-auth-living-svg', 'aria-hidden': 'true' });
  const tracks = create('g');
  const pulses = create('g');
  const junctions = create('g');
  svg.append(tracks, pulses, junctions);

  function layout() {
    const { clientWidth: width, clientHeight: viewportHeight } = scene;
    if (!width || !viewportHeight) return;

    const mobile = width <= 850;
    const container = mobile ? stage : scene;
    if (svg.parentNode !== container) container.prepend(svg);
    const verticalOrigin = mobile ? stage.getBoundingClientRect().top - stage.scrollTop : 0;
    const toScene = element => {
      const { left, right, top, bottom } = element.getBoundingClientRect();
      return { left, right, top: top - verticalOrigin, bottom: bottom - verticalOrigin };
    };
    const introBox = toScene(intro);
    const panelBox = toScene(panel);
    const contentBottom = mobile ? toScene(shell).bottom : viewportHeight;
    const height = mobile
      ? Math.max(viewportHeight, Math.ceil(contentBottom + parseFloat(getComputedStyle(stage).paddingBottom)))
      : viewportHeight;
    const { routes, nodes } = mobile
      ? mobileRoutes(width, height, introBox, panelBox, contentBottom)
      : desktopRoutes(width, height, introBox, panelBox);

    // Keep the original viewport scaling for strokes and dots across both traces.
    const scale = mobile ? Math.max(width / 390, viewportHeight / 844) : Math.max(width / 760, viewportHeight / 450);
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.style.height = mobile ? `${height}px` : '';
    routes.forEach((d, index) => {
      for (const [group, className, strokeWidth] of [
        [tracks, index > 1 ? 'th-lt-track th-lt-branch' : 'th-lt-track', index > 1 ? 1.15 : 1.5],
        [pulses, 'th-lt-pulse', 2.2],
      ]) {
        const path = group.children[index] ?? group.appendChild(create('path', { class: className, pathLength: 100 }));
        path.setAttribute('d', d);
        path.style.strokeWidth = strokeWidth * scale;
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
  for (const element of [scene, stage, shell, intro, panel]) observer.observe(element);
  layout();
  return () => observer.disconnect();
}
