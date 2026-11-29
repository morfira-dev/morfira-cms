import { expect, test } from '@playwright/test'
import type { components } from '../src/api/schema'

test('installs a selected extension bundle and shows it in diagnostics', async ({ page }) => {
  const catalogPath = '/api/v1/admin/extensions/remote'
  const manifestDigest = 'a'.repeat(64)
  const extension = {
    id: 'org.morfira.meadow', name: 'Meadow palettes', version: '1.0.0', provider: 'Meadow',
    apiVersion: 1, capabilities: ['theme.provide'], status: 'enabled',
  } satisfies components['schemas']['Extension']
  const installed = {
    ...extension, id: 'cms.morfira.core-observer', name: 'Morfira publication observer',
    provider: 'Morfira', capabilities: ['page.published.observe'],
  } satisfies components['schemas']['Extension']
  const writes: unknown[] = []
  let reads = 0
  let installedReads = 0

  page.on('request', (request) => {
    if (request.method() !== 'GET') return
    const path = new URL(request.url()).pathname
    if (path === catalogPath) reads += 1
    if (path === '/api/v1/admin/extensions') installedReads += 1
  })
  await page.route('**/api/v1/**', async (route) => {
    const path = new URL(route.request().url()).pathname
    if (path === '/api/v1/setup') return route.fulfill({ json: { required: false } })
    if (path === '/api/v1/auth/me') return route.fulfill({ json: {
      id: '2d1661fc-54a6-4a66-a123-3c8f006ee3db',
      email: 'owner@morfira.test', roles: ['ROLE_OWNER'], adminLocale: 'en',
    } })
    if (path === '/api/v1/auth/csrf') return route.fulfill({ json: { token: 'test-csrf' } })
    if (path === '/api/v1/admin/extensions') return route.fulfill({ json: { apiVersion: 1, items: [installed] } })
    if (path === catalogPath && route.request().method() === 'POST') {
      writes.push(route.request().postDataJSON())
      return route.fulfill({ status: 201, json: extension })
    }
    if (path === catalogPath) return route.fulfill({ json: {
      configured: true,
      items: [{ extension, sha256: manifestDigest, state: 'available' }],
    } satisfies components['schemas']['RemoteExtensionCatalogResponse'] })
    return route.abort()
  })

  await page.goto('/admin/extensions')
  const browse = page.getByRole('button', { name: 'Browse extension catalog', exact: true })
  await expect(page.getByText('Morfira publication observer', { exact: true })).toBeVisible()
  expect(installedReads).toBe(1)
  expect(reads).toBe(0)
  await browse.click()
  const catalog = page.getByRole('dialog', { name: 'Extension catalog', exact: true })
  const row = catalog.getByRole('row').filter({ hasText: extension.name })
  await expect(row.getByText('Ready to install', { exact: true })).toBeVisible()
  await expect(row.getByText('Theme bundle', { exact: true })).toBeVisible()
  expect(reads).toBe(1)
  await row.getByRole('button', { name: 'Install extension', exact: true }).click()
  await expect(row.getByText('Extension installed', { exact: true })).toBeVisible()
  expect(writes).toEqual([{ id: extension.id, sha256: manifestDigest }])
  await catalog.getByRole('button', { name: 'Close', exact: true }).click()
  await expect(page.getByRole('heading', { name: extension.name, exact: true })).toBeVisible()
  await expect(page.getByText('Morfira publication observer', { exact: true })).toBeVisible()
  expect(installedReads).toBe(1)
})
