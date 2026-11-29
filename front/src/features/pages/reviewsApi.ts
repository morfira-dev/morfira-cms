import type { components } from '../../api/schema'
import { apiFetch, readApiError } from '../../api/http'
import type { PublicationSchedule } from '../publishing/api'
import type { PublishedPage } from './api'

export type PageReview = components['schemas']['PageReview']
export type DecidePageReview = components['schemas']['DecidePageReviewRequest']

export class PublishPageReviewError extends Error {
  constructor(message: string, readonly status: number) {
    super(message)
  }
}

export async function getPageReviews(
  filters: { status?: PageReview['status']; pageId?: string; limit?: number },
  signal?: AbortSignal,
): Promise<PageReview[]> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  if (filters.pageId) query.set('pageId', filters.pageId)
  if (filters.limit !== undefined) query.set('limit', String(filters.limit))
  const response = await apiFetch(`/api/v1/admin/page-reviews?${query}`, { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return ((await response.json()) as components['schemas']['PageReviewCollection']).items
}

export async function submitPageReview(pageId: string, revision: number, signal?: AbortSignal): Promise<PageReview> {
  const payload: components['schemas']['CreatePageReviewRequest'] = { revision }
  const response = await apiFetch(`/api/v1/admin/pages/${pageId}/reviews`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    signal,
  })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PageReview
}

export async function decidePageReview(reviewId: string, payload: DecidePageReview, signal?: AbortSignal): Promise<PageReview> {
  const response = await apiFetch(`/api/v1/admin/page-reviews/${reviewId}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    signal,
  })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PageReview
}

export async function publishPageReview(reviewId: string, signal?: AbortSignal): Promise<PublishedPage> {
  const response = await apiFetch(`/api/v1/admin/page-reviews/${encodeURIComponent(reviewId)}/publish`, { method: 'POST', signal })
  if (!response.ok) throw new PublishPageReviewError(await readApiError(response), response.status)
  return (await response.json()) as PublishedPage
}

export async function schedulePageReview(reviewId: string, scheduledAt: string, signal?: AbortSignal): Promise<PublicationSchedule> {
  const payload: components['schemas']['SchedulePageReviewRequest'] = { scheduledAt }
  const response = await apiFetch(`/api/v1/admin/page-reviews/${encodeURIComponent(reviewId)}/schedule`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    signal,
  })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PublicationSchedule
}
