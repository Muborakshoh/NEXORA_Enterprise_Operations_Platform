/** The documentation names only things that exist, and the API reference names every endpoint. */

import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { ROUTES } from './routes';

const FILES = ['README.md', 'ARCHITECTURE.md', 'AUTHENTICATION_GUIDE.md', 'backend/README.md'];
const read = (file: string) => readFileSync(file, 'utf8');
const all = (text: string, pattern: RegExp) => [...text.matchAll(pattern)].map((match) => match[1]);

/** `GET POST /customers` => GET /customers, POST /customers */
const endpoints = (text: string) =>
  [...text.matchAll(/`((?:(?:GET|POST|PUT|PATCH|DELETE) )+)(\/[^`\s?]*)`/g)]
    .flatMap(([, methods, path]) => methods.trim().split(' ').map((method) => `${method} ${path}`));

const known = ROUTES.map(({ method, path }) => `${method} /${path}`);
const services = ['docker-compose.yml', 'docker-compose.prod.yml']
  .flatMap((file) => all(read(file).split(/^services:$/m)[1].split(/^networks:$/m)[0], /^ {2}([a-z]+):$/gm));

describe.each(FILES)('%s', (file) => {
  const text = read(file);

  it('links to files that exist', () => {
    const links = all(text, /\]\((?!https?:|#)([^)#]+)/g);
    expect(links.filter((link) => !existsSync(join(dirname(file), link)))).toEqual([]);
  });

  it('names endpoints that exist', () => {
    expect(endpoints(text).filter((endpoint) => !known.includes(endpoint))).toEqual([]);
    const urls = all(text, /localhost:8000\/api\/v1\/([\w/-]+)/g);
    expect(urls.filter((url) => !ROUTES.some(({ path }) => path === url))).toEqual([]);
  });

  it('names scripts and services that exist', () => {
    const npm = JSON.parse(read('package.json')).scripts;
    const composer = JSON.parse(read('backend/composer.json')).scripts;
    expect(all(text, /npm run ([\w:]+)/g).filter((name) => !npm[name])).toEqual([]);
    expect(all(text, /exec app composer (\w+)/g).filter((name) => !composer[name])).toEqual([]);
    expect(all(text, /docker compose [^\n`]*?(?:exec(?: -T| -e \S+)*|restart|stop|logs -f) ([a-z]+)/g)
      .filter((name) => !services.includes(name))).toEqual([]);
  });
});

it('the API reference names every endpoint', () => {
  const documented = endpoints(read('backend/README.md'));
  expect(known.filter((endpoint) => !documented.includes(endpoint))).toEqual([]);
});
