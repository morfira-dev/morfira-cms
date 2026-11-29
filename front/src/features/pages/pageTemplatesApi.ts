import type { components } from '../../api/schema'
import { apiFetch, readApiError } from '../../api/http'

export type PageTemplate = components['schemas']['PageTemplate']
export type CreatePageTemplateRequest = components['schemas']['CreatePageTemplateRequest']

export class PageTemplateConflict extends Error {}

export async function getPageTemplates(signal?: AbortSignal): Promise<PageTemplate[]> {
  const response = await apiFetch('/api/v1/admin/page-templates', { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return ((await response.json()) as components['schemas']['PageTemplateCollection']).items
}

export async function createPageTemplate(request: CreatePageTemplateRequest, signal?: AbortSignal): Promise<PageTemplate> {
  const response = await apiFetch('/api/v1/admin/page-templates', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(request),
    signal,
  })
  if (response.status === 409) throw new PageTemplateConflict(await readApiError(response))
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PageTemplate
}
