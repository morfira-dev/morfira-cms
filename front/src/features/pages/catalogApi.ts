import type { components } from '../../api/schema'
import { apiFetch, readApiError } from '../../api/http'

export type Theme = components['schemas']['Theme']
export type InstallThemeRequest = components['schemas']['InstallThemeRequest']
export type RemoteThemeCatalogResponse = components['schemas']['RemoteThemeCatalogResponse']
export type RemoteThemeInstallRequest = components['schemas']['RemoteThemeInstallRequest']
export type ReusableSection = components['schemas']['ReusableSection']
export type ReusableSectionUsage = components['schemas']['ReusableSectionUsage']
export type ReusableSectionUsageCollection = components['schemas']['ReusableSectionUsageCollection']
export type RefreshReusableSectionRequest = components['schemas']['RefreshReusableSectionRequest']
export type RefreshReusableSectionResult = components['schemas']['RefreshReusableSectionResult']
export type UpdateReusableSectionResponse = components['schemas']['UpdateReusableSectionResponse']
type UpdateReusableSectionRequest = components['schemas']['UpdateReusableSectionRequest']

export class ReusableSectionConflict extends Error {}

export class ThemeInstallError extends Error {
  constructor(message: string, readonly status: number) {
    super(message)
  }
}

export class RemoteThemeCatalogError extends Error {
  constructor(message: string, readonly status: number) {
    super(message)
  }
}

export async function getThemes(signal?: AbortSignal): Promise<Theme[]> {
  const response = await apiFetch('/api/v1/admin/themes', { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return ((await response.json()) as components['schemas']['ThemeCollection']).items
}

export async function installTheme(manifest: InstallThemeRequest, signal?: AbortSignal): Promise<Theme> {
  const response = await apiFetch('/api/v1/admin/themes/install', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(manifest),
    signal,
  })
  if (!response.ok) throw new ThemeInstallError(await readApiError(response), response.status)
  return (await response.json()) as Theme
}

const remoteThemeCatalogUrl = '/api/v1/admin/themes/remote'

export async function getRemoteThemeCatalog(signal?: AbortSignal): Promise<RemoteThemeCatalogResponse> {
  const response = await apiFetch(remoteThemeCatalogUrl, { signal })
  if (!response.ok) throw new RemoteThemeCatalogError(await readApiError(response), response.status)
  return (await response.json()) as RemoteThemeCatalogResponse
}

export async function installRemoteTheme(request: RemoteThemeInstallRequest, signal?: AbortSignal): Promise<Theme> {
  const response = await apiFetch(remoteThemeCatalogUrl, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(request),
    signal,
  })
  if (!response.ok) throw new RemoteThemeCatalogError(await readApiError(response), response.status)
  return (await response.json()) as Theme
}

export async function getReusableSections(signal?: AbortSignal): Promise<ReusableSection[]> {
  const response = await apiFetch('/api/v1/admin/sections', { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return ((await response.json()) as components['schemas']['ReusableSectionCollection']).items
}

export async function createReusableSection(section: components['schemas']['CreateReusableSectionRequest'], signal?: AbortSignal): Promise<ReusableSection> {
  const response = await apiFetch('/api/v1/admin/sections', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(section),
    signal,
  })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as ReusableSection
}

export async function updateReusableSection(
  section: ReusableSection,
  blocks: ReusableSection['blocks'],
  signal?: AbortSignal,
  options: Pick<UpdateReusableSectionRequest, 'syncLinkedDrafts' | 'autoSyncLinkedDrafts'> = {},
): Promise<UpdateReusableSectionResponse> {
  const payload: UpdateReusableSectionRequest = {
    name: section.name,
    version: section.version,
    blocks,
    ...options,
  }
  const response = await apiFetch(`/api/v1/admin/sections/${section.id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    signal,
  })
  if (response.status === 409 || response.status === 404) {
    throw new ReusableSectionConflict(await readApiError(response))
  }
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as UpdateReusableSectionResponse
}

export async function deleteReusableSection(id: string, signal?: AbortSignal): Promise<void> {
  const response = await apiFetch(`/api/v1/admin/sections/${id}`, { method: 'DELETE', signal })
  if (!response.ok) throw new Error(await readApiError(response))
}

export async function getReusableSectionUsage(id: string, limit: number, offset: number, signal?: AbortSignal): Promise<ReusableSectionUsageCollection> {
  const query = new URLSearchParams({ limit: String(limit), offset: String(offset) })
  const response = await apiFetch(`/api/v1/admin/sections/${id}/usage?${query}`, { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as ReusableSectionUsageCollection
}

export async function refreshReusableSection(id: string, request: RefreshReusableSectionRequest, signal?: AbortSignal): Promise<RefreshReusableSectionResult[]> {
  const response = await apiFetch(`/api/v1/admin/sections/${id}/refresh`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(request),
    signal,
  })
  if (response.status === 409) throw new ReusableSectionConflict(await readApiError(response))
  if (!response.ok) throw new Error(await readApiError(response))
  return ((await response.json()) as components['schemas']['RefreshReusableSectionReport']).items
}
