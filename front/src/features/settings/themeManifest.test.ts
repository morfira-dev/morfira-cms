import { afterEach, describe, expect, it, vi } from 'vitest'
import { resetCsrfToken } from '../../api/http'
import {
  getRemoteThemeCatalog, installRemoteTheme, installTheme,
  type InstallThemeRequest, type RemoteThemeCatalogResponse, type Theme,
} from '../pages/catalogApi'
import { parseThemeManifest } from './themeManifest'

const manifest: InstallThemeRequest = {
  formatVersion: 1,
  id: 'evergreen',
  name: 'Evergreen',
  version: '1.0.0',
  palette: { background: '#112233', surface: '#F8F8F8', text: '#102030', accent: '#345a40' },
}

afterEach(() => {
  vi.unstubAllGlobals()
  resetCsrfToken()
})

describe('theme manifest parsing', () => {
  it('accepts an exact JSON manifest with hexadecimal palette colors', () => {
    expect(parseThemeManifest(JSON.stringify(manifest))).toEqual(manifest)
  })

  it('rejects extra manifest fields and unsupported palette values', () => {
    expect(parseThemeManifest(JSON.stringify({ ...manifest, template: 'custom.twig' }))).toBeNull()
    expect(parseThemeManifest(JSON.stringify({ ...manifest, palette: { ...manifest.palette, accent: 'url(example)' } }))).toBeNull()
    expect(parseThemeManifest(JSON.stringify({ ...manifest, palette: { ...manifest.palette, accent: '#345a40\n' } }))).toBeNull()
    expect(parseThemeManifest('[]')).toBeNull()
    expect(() => parseThemeManifest('{')).toThrow(SyntaxError)
  })
})

describe('theme installation API', () => {
  it('submits a staged manifest with CSRF and reads the installed descriptor', async () => {
    const theme: Theme = {
      id: manifest.id, name: manifest.name, version: manifest.version, templates: [{ id: 'standard', name: 'Standard' }], regions: ['main'],
    }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(theme, { status: 201 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(installTheme(manifest, controller.signal)).resolves.toEqual(theme)

    const [url, request] = fetchMock.mock.calls[1]
    expect(url).toBe('/api/v1/admin/themes/install')
    expect(request).toMatchObject({ method: 'POST', signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(request?.headers).get('X-CSRF-Token')).toBe('csrf-token')
    expect(JSON.parse(String(request?.body))).toEqual(manifest)
  })
})

describe('remote theme catalog API', () => {
  it('reads the catalog on demand and installs only the displayed theme ID and digest', async () => {
    const theme: Theme = {
      id: manifest.id, name: manifest.name, version: manifest.version, templates: [{ id: 'standard', name: 'Standard' }], regions: ['main'],
    }
    const sha256 = 'ab'.repeat(32)
    const catalog: RemoteThemeCatalogResponse = { configured: true, items: [{ theme, sha256, state: 'available' }] }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json(catalog))
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(theme, { status: 201 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getRemoteThemeCatalog(controller.signal)).resolves.toEqual(catalog)
    const [catalogUrl, catalogRequest] = fetchMock.mock.calls[0]
    expect(catalogUrl).toBe('/api/v1/admin/themes/remote')
    expect(catalogRequest).toMatchObject({ signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(catalogRequest?.headers).get('X-CSRF-Token')).toBeNull()
    await expect(installRemoteTheme({ id: theme.id, sha256 }, controller.signal)).resolves.toEqual(theme)
    const [installUrl, installRequest] = fetchMock.mock.calls[2]
    expect(installUrl).toBe(catalogUrl)
    expect(installRequest).toMatchObject({ method: 'POST', signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(installRequest?.headers).get('X-CSRF-Token')).toBe('csrf-token')
    expect(JSON.parse(String(installRequest?.body))).toEqual({ id: theme.id, sha256 })
  })

  it('retains service unavailable and digest conflict status for recovery in Studio', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ error: 'Catalog unavailable.' }, { status: 502 }))
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json({ error: 'Catalog item changed.' }, { status: 409 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getRemoteThemeCatalog()).rejects.toMatchObject({ message: 'Catalog unavailable.', status: 502 })
    await expect(installRemoteTheme({ id: manifest.id, sha256: 'ab'.repeat(32) })).rejects.toMatchObject({
      message: 'Catalog item changed.', status: 409,
    })
  })
})
