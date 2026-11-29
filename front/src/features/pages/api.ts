import type { components } from '../../api/schema'
import { apiFetch, readApiError } from '../../api/http'
import { readPagePublicationError } from '../publishing/pageApprovalError'

type PageCollection = components['schemas']['PageCollection']
export type PageBlock = components['schemas']['PageBlock']
export type PageSectionLink = components['schemas']['PageSectionLink']
export type PageSummary = components['schemas']['Page']
export type PageUpdate = components['schemas']['UpdatePageRequest']
export type PublishedPage = components['schemas']['PublishedPage']
export type PublishedRedirect = components['schemas']['PublishedRedirect']
export type PageRevision = components['schemas']['PageRevision']

export async function getPages(signal?: AbortSignal): Promise<PageSummary[]> {
  const response = await apiFetch('/api/v1/admin/pages', { signal })

  if (!response.ok) {
    throw new Error(await readApiError(response))
  }

  const body = (await response.json()) as PageCollection
  return body.items
}

export async function createPage(title: string, slug: string, locale = 'en', translationGroupId?: string, templateId?: string): Promise<PageSummary> {
  const payload: components['schemas']['CreatePageRequest'] = {
    title, slug, locale,
    ...(translationGroupId ? { translationGroupId } : {}),
    ...(templateId ? { templateId } : {}),
  }
  const response = await apiFetch('/api/v1/admin/pages', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  })

  if (!response.ok) {
    throw new Error(await readApiError(response))
  }

  return (await response.json()) as PageSummary
}

export async function updatePage(id: string, revision: PageUpdate): Promise<PageSummary> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(revision),
  })

  if (!response.ok) {
    throw new Error(await readApiError(response))
  }

  return (await response.json()) as PageSummary
}

export async function deletePage(id: string): Promise<void> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}`, { method: 'DELETE' })
  if (!response.ok) throw new Error(await readApiError(response))
}

export async function publishPage(id: string, version: number): Promise<PublishedPage> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/publish`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ version }),
  })

  if (!response.ok) {
    throw await readPagePublicationError(response)
  }

  return (await response.json()) as PublishedPage
}

export async function unpublishPage(id: string): Promise<void> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/publish`, { method: 'DELETE' })

  if (!response.ok) {
    throw new Error(await readApiError(response))
  }
}

export async function getPageRedirects(id: string, signal?: AbortSignal): Promise<PublishedRedirect[]> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/redirects`, { signal })

  if (!response.ok) {
    throw new Error(await readApiError(response))
  }

  const body = (await response.json()) as components['schemas']['PublishedRedirectCollection']
  return body.items
}

export async function createPageRedirect(id: string, sourceSlug: string): Promise<PublishedRedirect> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/redirects`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ sourceSlug }) })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PublishedRedirect
}

export async function deletePageRedirect(id: string, sourceSlug: string): Promise<void> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/redirects/${encodeURIComponent(sourceSlug)}`, { method: 'DELETE' })
  if (!response.ok) throw new Error(await readApiError(response))
}

export async function getPageRevisions(id: string, signal?: AbortSignal): Promise<PageRevision[]> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/revisions`, { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return ((await response.json()) as components['schemas']['PageRevisionCollection']).items
}

export async function restorePageRevision(id: string, revision: number, version: number): Promise<PageSummary> {
  const response = await apiFetch(`/api/v1/admin/pages/${id}/revisions/${revision}/restore`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ version }),
  })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PageSummary
}
