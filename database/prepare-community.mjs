import { readFile, writeFile } from 'node:fs/promises';
import { INITIAL_THREADS } from '../frontend/prototype/concepts/obsidian-bordeaux/data.js';

const [sourcePath, outputPath] = process.argv.slice(2);
if (!sourcePath || !outputPath || sourcePath === outputPath) {
  throw new Error('Use node database/prepare-community.mjs <original-export> <prepared-dataset>.');
}

const data = JSON.parse(await readFile(sourcePath, 'utf8'));
const prototypeThreads = new Map(INITIAL_THREADS.map((item) => [item.title, item]));
for (const thread of data.threads) {
  const approved = prototypeThreads.get(thread.title);
  if (!approved) throw new Error(`No matching approved prototype thread for source thread ${thread.id}.`);
  thread.tags = approved.tags ?? [];
}
for (const account of data.users) {
  delete account.password_hash;
  delete account.password;
}

await writeFile(outputPath, JSON.stringify(data, null, 2) + '\n', { flag: 'wx' });
console.log(`Prepared ${data.users.length} users, ${data.threads.length} threads, and ${data.replies.length} replies.`);
