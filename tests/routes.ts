/** The real routes of the backend, so that a stub cannot answer for an endpoint that does not exist. */

import { readFileSync } from 'node:fs';

const source = readFileSync('backend/routes/api.php', 'utf8');
const RESOURCE = { index: ['GET', ''], store: ['POST', ''], show: ['GET', '/{id}'], update: ['PUT', '/{id}'], destroy: ['DELETE', '/{id}'] };

/** Paths without /api/v1, as they stand in the route file: customers/{id} */
export const ROUTES = [
  ...[...source.matchAll(/Route::(get|post|put|patch|delete)\('\/?([^']+)'/g)].map(([, method, path]) => [method.toUpperCase(), path]),
  ...[...source.matchAll(/Route::apiResource\('([^']+)'[^;]*?(?:->only\(\[([^\]]*)\]\))?;/g)].flatMap(([, path, only]) =>
    Object.entries(RESOURCE)
      .filter(([action]) => !only || only.includes(`'${action}'`))
      .map(([, [method, suffix]]) => [method, path + suffix])),
].map(([method, path]) => ({ method, path }));

const routes = ROUTES.map(({ method, path }) => ({ method, path: new RegExp(`^/api/v1/${path.replace(/\{\w+\}/g, '[^/]+')}$`) }));

export const isRoute = (method: string, url: string) =>
  routes.some((route) => route.method === method && route.path.test(new URL(url, 'http://localhost').pathname));
