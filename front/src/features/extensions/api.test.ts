import { afterEach, describe, expect, it, vi } from 'vitest'
import { resetCsrfToken } from '../../api/http'
import { getRemoteExtensionCatalog, installRemoteExtension, type Extension, type RemoteExtensionCatalogResponse } from './api'

const extension: Extension = {
  id: 'evergreen-bundle',
  name: 'Evergreen Bundle',
  provider: 'Morfira',
  version: '1.0.0',
  apiVersion: 1,
  capabilities: ['theme.provide'],
  status: 'enabled',
}
const sha256 = 'ab'.repeat(32)

afterEach(() => {
  vi.unstubAllGlobals()
  resetCsrfToken()
})

describe('remote extension catalog API', () => {
  it('reads the catalog and installs a selected extension by ID and digest with CSRF', async () => {
    const catalog: RemoteExtensionCatalogResponse = { configured: true, items: [{ extension, sha256, state: 'available' }] }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json(catalog))
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(extension, { status: 201 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getRemoteExtensionCatalog(controller.signal)).resolves.toEqual(catalog)
    const [catalogUrl, catalogRequest] = fetchMock.mock.calls[0]
    expect(catalogUrl).toBe('/api/v1/admin/extensions/remote')
    expect(catalogRequest).toMatchObject({ signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(catalogRequest?.headers).get('X-CSRF-Token')).toBeNull()
    await expect(installRemoteExtension({ id: extension.id, sha256 }, controller.signal)).resolves.toEqual(extension)
    const [installUrl, installRequest] = fetchMock.mock.calls[2]
    expect(installUrl).toBe(catalogUrl)
    expect(installRequest).toMatchObject({ method: 'POST', signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(installRequest?.headers).get('X-CSRF-Token')).toBe('csrf-token')
    expect(JSON.parse(String(installRequest?.body))).toEqual({ id: extension.id, sha256 })
  })

  it('preserves catalog service and digest conflict errors for Studio recovery', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ error: 'Catalog unavailable.' }, { status: 503 }))
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json({ error: 'Catalog item changed.' }, { status: 409 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getRemoteExtensionCatalog()).rejects.toMatchObject({ message: 'Catalog unavailable.', status: 503 })
    await expect(installRemoteExtension({ id: extension.id, sha256 })).rejects.toMatchObject({
      message: 'Catalog item changed.', status: 409,
    })
  })
})
