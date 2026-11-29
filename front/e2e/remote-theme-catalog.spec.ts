import { expect, test } from '@playwright/test'
import type { components } from '../src/api/schema'

test('selects a remote theme by digest and refreshes a stale catalog', async ({ page }) => {
  const catalogPath = '/api/v1/admin/themes/remote'
  const initialDigest = 'a'.repeat(64)
  const currentDigest = 'b'.repeat(64)
  const theme = {
    id: 'meadow', name: 'Meadow', version: '1.0.0',
    templates: [{ id: 'standard', name: 'Standard' }], regions: ['header', 'content', 'footer'],
  } satisfies components['schemas']['Theme']
  const reads: string[] = []
  const writes: unknown[] = []

  page.on('request', (request) => {
    if (request.method() === 'GET' && new URL(request.url()).pathname === catalogPath) reads.push(request.url())
  })
  await page.route('**/api/v1/**', async (route) => {
    const path = new URL(route.request().url()).pathname
    if (path === '/api/v1/setup') return route.fulfill({ json: { required: false } })
    if (path === '/api/v1/auth/me') return route.fulfill({ json: {
      id: '2d1661fc-54a6-4a66-a123-3c8f006ee3db',
      email: 'owner@morfira.test', roles: ['ROLE_OWNER'], adminLocale: 'en',
    } })
    if (path === '/api/v1/admin/settings') return route.fulfill({ json: {
      siteName: 'Morfira', defaultLocale: 'en', timezone: 'UTC', version: 1,
      updatedAt: '2026-01-01T00:00:00Z', requirePageApproval: false,
    } })
    if (path === '/api/v1/auth/csrf') return route.fulfill({ json: { token: 'test-csrf' } })
    if (path === catalogPath && route.request().method() === 'POST') {
      writes.push(route.request().postDataJSON())
      return writes.length === 1
        ? route.fulfill({ status: 409, json: { error: 'The manifest changed.' } })
        : route.fulfill({ status: 201, json: theme })
    }
    if (path === catalogPath) {
      const catalog = {
        configured: true,
        items: [
          { theme, sha256: writes.length === 0 ? initialDigest : currentDigest, state: 'available' },
          { theme: { ...theme, id: 'morfira', name: 'Conflicting theme' }, sha256: initialDigest, state: 'conflict' },
        ],
      } satisfies components['schemas']['RemoteThemeCatalogResponse']
      return route.fulfill({ json: catalog })
    }
    return route.abort()
  })

  await page.goto('/admin/settings')
  const browse = page.getByRole('button', { name: 'Browse theme catalog' })
  await expect(browse).toBeVisible()
  expect(reads).toHaveLength(0)
  await browse.click()
  const catalog = page.getByRole('dialog', { name: 'Theme catalog' })
  const row = catalog.getByRole('row').filter({ hasText: 'Meadow' })
  const install = row.getByRole('button', { name: 'Install theme' })
  await expect(row.getByText('Available', { exact: true })).toBeVisible()
  expect(reads).toHaveLength(1)
  await expect(catalog.getByRole('row').filter({ hasText: 'Conflicting theme' }).getByText('Theme conflict')).toBeVisible()
  await install.click()
  await expect(catalog.getByText(/Refresh the catalog before retrying/)).toBeVisible()
  await expect(install).toBeDisabled()
  await catalog.getByRole('button', { name: 'Refresh catalog' }).click()
  await expect(install).toBeEnabled()
  await install.click()
  await expect(row.getByText('Installed', { exact: true })).toBeVisible()
  await expect(install).toHaveCount(0)
  expect(reads).toHaveLength(2)
  expect(writes).toEqual([{ id: theme.id, sha256: initialDigest }, { id: theme.id, sha256: currentDigest }])
})
