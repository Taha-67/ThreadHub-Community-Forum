export const USERNAME_COLOR_PRESETS = [
  { id: 'default', name: 'Silver Bone', hex: '#EAE2E5', note: 'Balanced high-contrast neutral' },
  { id: 'velvet-rose', name: 'Oxblood Ruby', hex: '#D96574', note: 'Deep clearcoat garnet tint' },
  { id: 'silk-ember', name: 'Roasted Copper', hex: '#E28674', note: 'Warm metallic ember highlight' },
  { id: 'champagne', name: 'Champagne Gold', hex: '#E6C692', note: 'Editorial warm sand' },
  { id: 'mineral-sage', name: 'Mineral Sage', hex: '#90D4B0', note: 'Muted botanical green' },
  { id: 'frost-slate', name: 'Frost Slate', hex: '#93C6F6', note: 'Crushed steel blue' },
  { id: 'mist-violet', name: 'Mist Violet', hex: '#C6A8F4', note: 'Low-glare amethyst' },
  { id: 'soft-ochre', name: 'Soft Ochre', hex: '#ECA87C', note: 'Roasted terracotta tint' },
];

export function formatRelativeTime(iso) {
  if (!iso) return '';
  const diffMs = Math.max(0, Date.now() - new Date(iso).getTime());
  const mins = Math.floor(diffMs / 60_000);
  if (mins < 1) return 'just now';
  if (mins < 60) return `${mins}m ago`;
  const hrs = Math.floor(mins / 60);
  if (hrs < 24) return `${hrs}h ago`;
  const days = Math.floor(hrs / 24);
  if (days < 30) return `${days}d ago`;
  return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export function formatJoinedDate(dateStr) {
  if (!dateStr) return 'Member';
  const d = new Date(dateStr);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
}

export function formatCompactCount(num) {
  const n = Number(num) || 0;
  if (Math.abs(n) >= 1_000_000) return `${(n / 1_000_000).toFixed(1).replace(/\.0$/, '')}M`;
  if (Math.abs(n) >= 1_000) return `${(n / 1_000).toFixed(1).replace(/\.0$/, '')}k`;
  return String(n);
}

const ALLOWED_MEDIA_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);

export function validateMediaFile(file) {
  if (!file) return { ok: false, error: 'No image file provided.' };
  if (!ALLOWED_MEDIA_TYPES.has(file.type)) {
  return { ok: false, error: 'Unsupported format. Use JPEG, PNG, WebP, or GIF.' };
  }
  if (file.size > 5 * 1024 * 1024) {
  return { ok: false, error: 'File exceeds the 5 MB attachment cap.' };
  }
  return { ok: true };
}
