import type { components } from '../../api/schema'
import { apiFetch, readApiError } from '../../api/http'

export type Extension = components['schemas']['Extension']
export type RemoteExtensionCatalogResponse = components['schemas']['RemoteExtensionCatalogResponse']
export type RemoteExtensionInstallRequest = components['schemas']['RemoteExtensionInstallRequest']

export class RemoteExtensionCatalogError extends Error {
  constructor(message: string, readonly status: number) {
    super(message)
  }
}

const remoteExtensionCatalogUrl = '/api/v1/admin/extensions/remote'

export async function getExtensions(signal?: AbortSignal): Promise<{ apiVersion: number; items: Extension[] }> {
  const response = await apiFetch('/api/v1/admin/extensions', { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as components['schemas']['ExtensionCollection']
}

export async function getRemoteExtensionCatalog(signal?: AbortSignal): Promise<RemoteExtensionCatalogResponse> {
  const response = await apiFetch(remoteExtensionCatalogUrl, { signal })
  if (!response.ok) throw new RemoteExtensionCatalogError(await readApiError(response), response.status)
  return (await response.json()) as RemoteExtensionCatalogResponse
}

export async function installRemoteExtension(request: RemoteExtensionInstallRequest, signal?: AbortSignal): Promise<Extension> {
  const response = await apiFetch(remoteExtensionCatalogUrl, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(request),
    signal,
  })
  if (!response.ok) throw new RemoteExtensionCatalogError(await readApiError(response), response.status)
  return (await response.json()) as Extension
}
