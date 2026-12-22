// Copies the shared look from ../../design into design/, so that Deck is built and released without it.
import { cp, mkdir } from 'node:fs/promises';

const from = new URL('../../design/', import.meta.url);
const to = new URL('./design/', import.meta.url);
await mkdir(new URL('css/', to), { recursive: true });
await mkdir(new URL('fonts/', to), { recursive: true });
for (const file of [
  'css/tokens.css',
  'css/base.css',
  'css/components.css',
  'fonts/JetBrainsMono-Regular.woff2',
  'fonts/JetBrainsMono-Bold.woff2',
  'fonts/OFL.txt',
]) {
  await cp(new URL(file, from), new URL(file, to));
}
