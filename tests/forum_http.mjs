import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';

const base = new URL(process.env.THREADHUB_TEST_HTTP ?? 'http://127.0.0.1:8174/');
assert(base.protocol === 'http:' && ['127.0.0.1', 'localhost'].includes(base.hostname) && base.port, 'Use the isolated forum test router on a loopback port.');
const database = process.env.DB_NAME ?? '';
assert.match(database, /^threadhub_v2_test(?:_[a-z0-9]+)?$/, 'Use an isolated ThreadHub test schema.');
const identity = await fetch(new URL('/__threadhub/test-schema', base), { signal: AbortSignal.timeout(5_000) });
assert(identity.ok, 'The listening PHP server must advertise its test schema.');
assert.equal((await identity.json()).database, database, 'The PHP server must use the same isolated schema as the HTTP tests.');

const api = (name) => `api/${name}.php`;
const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

class BrowserSession {
  cookies = new Map();
  csrf;

  async send(path, body, expected = 200, withCsrf = true) {
    const headers = { Accept: 'application/json', Cookie: [...this.cookies].map(([name, value]) => name + '=' + value).join('; ') };
    const form = body instanceof FormData;
    if (body && !form) headers['Content-Type'] = 'application/json';
    if (body && withCsrf && this.csrf) headers['X-CSRF-Token'] = this.csrf;
    const response = await fetch(new URL(path, base), {
      method: body ? 'POST' : 'GET', headers, body: form ? body : body ? JSON.stringify(body) : undefined,
    });
    for (const cookie of response.headers.getSetCookie()) {
      const [pair, ...attributes] = cookie.split(';');
      const separator = pair.indexOf('=');
      const name = pair.slice(0, separator);
      const value = pair.slice(separator + 1);
      if (attributes.some((part) => /^\s*max-age=0$/i.test(part))) this.cookies.delete(name);
      else this.cookies.set(name, value);
    }
    const payload = await response.json();
    assert.equal(response.status, expected, `${path} returned ${response.status}`);
    assert.equal(payload.ok, expected < 400);
    if (payload.data?.csrf_token) this.csrf = payload.data.csrf_token;
    return payload.data;
  }

  async signIn(identity, password, expected = 200) {
    await this.send(api('auth'));
    return this.send(api('auth'), { action: 'login', identity, password }, expected);
  }
}

const newMember = async () => {
  const client = new BrowserSession();
  const username = 'http_' + randomBytes(5).toString('hex');
  const email = username + '@example.test';
  const password = 'classday';
  await client.send(api('auth'));
  await client.send(api('auth'), { action: 'register', username, email, display_name: 'HTTP verification', password, password_confirm: password, role: 'admin' }, 201);
  const signedIn = await client.signIn(username, password);
  assert.equal(signedIn.user.role, 'member');
  return { client, username, email, password };
};

const guest = new BrowserSession();
await guest.send(api('auth'));
const mountedFeed = await fetch(base);
assert.equal(mountedFeed.status, 200);
assert.match(await mountedFeed.text(), /data-forum-store="\/forum-store\.js"/);
assert.equal((await guest.send('index.php')).feed.pagination.per_page, 20);
await guest.send(api('threads'), { title: 'Guest write' }, 401);
await guest.send(api('notifications'), undefined, 401);
const a = await newMember();
const b = await newMember();
const secondA = new BrowserSession();
await secondA.signIn(a.email, a.password);
await a.client.send(api('threads'), { title: 'Missing CSRF' }, 403, false);

const first = await a.client.send(api('threads'), {
  title: 'Verified indoor plans ' + a.username, category_id: 1, content: 'An original discussion about indoor plans.', tags: ['test-integration'],
}, 201);
const second = await b.client.send(api('threads'), {
  title: 'Verified desk plan ' + b.username, category_id: 7, content: 'A second discussion for the parent validation test.',
}, 201);
await b.client.send(api('threads'), { action: 'update', thread_id: first.id, title: 'Forbidden edit' }, 403);
await b.client.send(api('threads'), { action: 'delete', thread_id: first.id }, 403);
await b.client.send(api('moderation'), { action: 'feature', thread_id: first.id, is_featured: true }, 403);
await b.client.send(api('moderation'), { action: 'delete_thread', thread_id: first.id }, 403);
const edited = await a.client.send(api('threads'), {
  action: 'update', thread_id: first.id, title: first.title + ' edited', category_id: 1, content: first.content,
});
assert.equal(edited.title, first.title + ' edited');
assert.equal((await a.client.send(api('solve'), { thread_id: first.id, is_solved: true })).is_solved, true);
const filtered = await guest.send(api('threads') + '?tag=test-integration&status=solved&q=indoor');
assert(filtered.feed.items.some((row) => row.id === first.id));
assert.equal(filtered.feed.pagination.per_page, 20);
const topicCategory = await guest.send(api('threads') + '?q=' + encodeURIComponent('#' + first.category.slug.toUpperCase()));
assert.equal(topicCategory.feed.filters.category, first.category.slug);
assert(topicCategory.feed.items.some((row) => row.id === first.id));
assert(topicCategory.feed.items.every((row) => row.category.slug === first.category.slug));
const topicTag = await guest.send(api('threads') + '?q=%23test-integration&status=solved');
assert(topicTag.feed.items.some((row) => row.id === first.id));
assert(topicTag.feed.items.every((row) => row.tags.includes('test-integration')));
const countedThread = api('threads') + '?id=' + first.id + '&count_view=1';
assert.equal((await guest.send(countedThread)).thread.views, first.views + 1);
assert.equal((await guest.send(countedThread)).thread.views, first.views + 1);
assert.equal((await new BrowserSession().send(countedThread)).thread.views, first.views + 2);

const root = await b.client.send(api('replies'), {
  thread_id: first.id, content: `Reply for @${a.username} about the indoor plan.`,
}, 201);
await a.client.send(api('replies'), { thread_id: first.id, content: ' \n\t\u00a0\u2003' }, 422);
await a.client.send(api('replies'), { action: 'edit', reply_id: root.id, content: 'Forbidden edit' }, 403);
await a.client.send(api('replies'), { action: 'delete', reply_id: root.id }, 403);
await guest.send(api('replies'), { thread_id: first.id, content: 'Guest reply' }, 401);
const child = await a.client.send(api('replies'), {
  thread_id: first.id, parent_id: root.id, content: 'A nested reply with a catalog animation 🎉', catalog_gif: 'gif_angry_102',
}, 201);
const media = await fetch(new URL(child.media_url, base));
assert.equal(media.headers.get('content-type'), 'image/gif');
assert.equal(media.status, 200);
await b.client.send(api('replies'), { thread_id: second.id, parent_id: root.id, content: 'Invalid parent' }, 422);
await a.client.send(api('replies'), { action: 'edit', reply_id: child.id, content: 'Updated nested reply 🎉' });

const file = new FormData();
file.set('thread_id', String(first.id));
const image = await readFile(new URL('../frontend/prototype/shared/assets/avatars/alex.jpg', import.meta.url));
file.set('media', new Blob([image], { type: 'image/jpeg' }), 'attachment.jpg');
const uploaded = await a.client.send(api('replies'), file, 201);
assert.equal((await fetch(new URL(uploaded.media_url, base))).headers.get('content-type'), 'image/jpeg');
const textEdit = await a.client.send(api('replies'), { action: 'edit', reply_id: uploaded.id, content: 'Keep the current attachment.' });
assert.equal(textEdit.media_url, uploaded.media_url);
const replacement = new FormData();
replacement.set('action', 'edit');
replacement.set('reply_id', String(uploaded.id));
replacement.set('content', 'Replace the attachment.');
replacement.set('media', new Blob([image], { type: 'image/jpeg' }), 'replacement.jpg');
const replaced = await a.client.send(api('replies'), replacement);
assert.notEqual(replaced.media_url, uploaded.media_url);
assert.equal((await fetch(new URL(replaced.media_url, base))).status, 200);
assert.equal((await fetch(new URL(uploaded.media_url, base))).status, 404);
await a.client.send(api('replies'), { thread_id: first.id, catalog_gif: 'not-in-catalog' }, 422);

await b.client.send(api('replies'), { action: 'delete', reply_id: root.id });
const nested = await guest.send(api('threads') + '?id=' + first.id);
assert(nested.replies.flat.some((row) => row.parent_id === root.id && row.id === child.id));
assert(nested.replies.flat.find((row) => row.id === root.id).is_deleted);

for (const value of [1, -1, 0, 1]) {
  const result = await b.client.send(api('vote'), { target_type: 'thread', target_id: first.id, value });
  assert.equal(result.user_vote, value);
}
await a.client.send(api('save'), { thread_id: first.id, saved: true });
const persisted = await secondA.send(api('save'));
assert(persisted.items.some((row) => row.id === first.id));
assert.equal((await guest.send(api('threads') + '?id=' + first.id)).thread.score, 1);
await a.client.send(api('save'), { thread_id: first.id, saved: false });

await a.client.send(api('preferences'), { theme: 'dark', left_sidebar_collapsed: true });
await a.client.send(api('preferences'), { right_sidebar_collapsed: true });
const prefs = await secondA.send(api('preferences'));
assert.deepEqual([prefs.theme, prefs.left_sidebar_collapsed, prefs.right_sidebar_collapsed], ['dark', true, true]);
const profile = await a.client.send(api('profile'), { display_name: 'Updated member', bio: 'Verification bio', username_color: '#90D4B0' });
assert.equal(profile.display_name, 'Updated member');
const svg = new Blob(['<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>'], { type: 'image/svg+xml' });
const invalidDiscussion = new FormData();
invalidDiscussion.set('title', 'Invalid image test');
invalidDiscussion.set('category_id', '1');
invalidDiscussion.set('content', 'Only approved formats are accepted.');
invalidDiscussion.set('media', svg, 'image.svg');
await a.client.send(api('threads'), invalidDiscussion, 422);
const avatarForm = new FormData();
avatarForm.set('avatar', svg, 'avatar.svg');
await a.client.send(api('profile'), avatarForm, 422);
avatarForm.set('avatar', new Blob([image], { type: 'image/jpeg' }), 'avatar.jpg');
const avatar = await a.client.send(api('profile'), avatarForm);
assert.equal((await fetch(new URL(avatar.avatar_url, base))).headers.get('content-type'), 'image/jpeg');
assert.equal((await secondA.send(api('auth'))).user.avatar_url, avatar.avatar_url);
const removedAvatar = await a.client.send(api('profile'), { remove_avatar: true });
assert.equal(removedAvatar.avatar_url, null);
assert.equal((await fetch(new URL(avatar.avatar_url, base))).status, 404);
assert((await secondA.send(api('my-posts'))).replies.items.some((row) => row.id === child.id));
assert((await guest.send(api('search-suggest') + '?q=' + encodeURIComponent('@' + a.username))).members.some((member) => member.id === profile.id));

const inbox = await a.client.send(api('notifications'));
const votes = inbox.items.filter((row) => row.type === 'upvote' && row.thread_id === first.id);
assert.equal(votes.length, 1);
assert(inbox.items.some((row) => row.type === 'badge'));
const mention = await b.client.send(api('replies'), { thread_id: second.id, content: `Please review this, @${a.username}.` }, 201);
const mentionInbox = await a.client.send(api('notifications') + '?filter=unread');
const alert = mentionInbox.items.find((row) => row.reply_id === mention.id && row.type === 'mention');
assert(alert);
await b.client.send(api('notifications'), { action: 'mark_read', notification_id: alert.id });
assert((await a.client.send(api('notifications') + '?filter=unread')).items.some((row) => row.id === alert.id));
assert.equal((await a.client.send(api('notifications'), { action: 'mark_read', notification_id: alert.id })).unread_count, mentionInbox.unread_count - 1);
assert.equal((await a.client.send(api('notifications'), { action: 'mark_all_read' })).unread_count, 0);

const php = process.env.THREADHUB_TEST_PHP ?? 'php';
execFileSync(php, ['database/promote-admin.php', b.username]);
assert.equal((await b.client.send(api('auth'))).authenticated, false);
assert.equal((await b.client.signIn(b.username, b.password)).user.role, 'admin');
await b.client.send(api('moderation'), { action: 'feature', thread_id: first.id, is_featured: true });
assert.equal((await guest.send(api('threads') + '?id=' + first.id)).thread.is_featured, true);
await b.client.send(api('moderation'), { action: 'delete_reply', reply_id: child.id });
await b.client.send(api('replies'), { thread_id: first.id, parent_id: uploaded.id, content: 'Nested reply for moderated deletion.' }, 201);
await b.client.send(api('moderation'), { action: 'delete_thread', thread_id: first.id });
await guest.send(api('threads') + '?id=' + first.id, undefined, 404);
assert.equal((await fetch(new URL(replaced.media_url, base))).status, 404);
await b.client.send(api('threads'), { action: 'delete', thread_id: second.id });
await guest.send(api('threads') + '?id=' + second.id, undefined, 404);

const recovery = new BrowserSession();
await recovery.send(api('auth'));
const generic = await recovery.send('forgot-password.php', { email: 'missing-' + a.email });
assert.deepEqual(await recovery.send('forgot-password.php', { email: a.email }), generic);
const linkPattern = /https?:\/\/\S+\/reset-password\.php#token=[a-f0-9]{64}/;
let link;
if (process.env.MAIL_DRIVER === 'capture') {
  const captured = await readFile('storage/logs/mail-capture.txt', 'utf8');
  const message = captured.split(/(?=^\[\d{4}-\d{2}-\d{2} [\d:]+ UTC\] To: )/m)
    .find((entry) => entry.split('\n', 1)[0].includes(`To: ${a.email} | Subject:`));
  link = message?.match(linkPattern)?.[0];
} else {
  const mailpit = new URL('http://127.0.0.1:8025/');
  for (let i = 0; !link && i < 40; i++) {
    const mail = await (await fetch(new URL('api/v1/messages', mailpit))).json();
    const match = (mail.messages ?? []).find((message) => message.To.some((recipient) => recipient.Address === a.email));
    if (match) {
      const content = await (await fetch(new URL('api/v1/message/' + match.ID, mailpit))).json();
      link = content.Text.match(linkPattern)?.[0];
    }
    if (!link) await delay(100);
  }
}
assert(link, 'Local mail capture contains a reset email for the registered account');
const resetUrl = new URL(link);
const token = new URLSearchParams(resetUrl.hash.slice(1)).get('token');
assert.equal(resetUrl.search, '');
assert.equal(resetUrl.origin, base.origin);
const resetPage = await fetch(resetUrl);
assert.equal(resetPage.headers.get('referrer-policy'), 'no-referrer');
assert(resetPage.headers.get('cache-control').includes('no-store'));
const nextPassword = 'newclass';
await recovery.send('reset-password.php', { token, password: nextPassword, password_confirm: nextPassword });
assert.equal((await secondA.send(api('auth'))).authenticated, false);
await recovery.send(api('auth'));
await recovery.send('reset-password.php', { token, password: nextPassword, password_confirm: nextPassword }, 422);
await recovery.signIn(a.username, a.password, 401);
await recovery.signIn(a.email, nextPassword);
const change = { action: 'change_password', current_password: nextPassword, password: 'finalday', password_confirm: 'finalday' };
await recovery.send(api('profile'), { ...change, current_password: 'wrong-password' }, 422);
await secondA.signIn(a.email, nextPassword);
await recovery.send(api('profile'), change);
assert.equal((await secondA.send(api('auth'))).authenticated, false);
assert.equal((await recovery.send(api('auth'), { action: 'logout' })).authenticated, false);
await recovery.signIn(a.username, nextPassword, 401);
await recovery.signIn(a.username, change.password);
assert.equal((await recovery.send(api('auth'), { action: 'logout' })).authenticated, false);
await recovery.send(api('save'), undefined, 401);

for (const path of ['C:/xampp/apache/logs/threadhub-access.log', 'C:/xampp/apache/logs/threadhub-error.log', 'storage/logs/app.log']) {
  const log = await readFile(path, 'utf8').catch((error) => error.code === 'ENOENT' ? '' : Promise.reject(error));
  assert(!log.includes(token), 'Reset credential appeared in an application or Apache log');
}
console.log('HTTP integration passed: session and roles, CRUD and nesting, votes and saves, uploads and GIFs, profile, search, notifications, recovery and password changes.');
