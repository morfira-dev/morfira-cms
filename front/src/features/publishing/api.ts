import type { components } from '../../api/schema'
import { apiFetch, readApiError } from '../../api/http'
import { readPagePublicationError } from './pageApprovalError'

export type PublicationSchedule = components['schemas']['PublicationSchedule']
export type PublicationTargetType = PublicationSchedule['targetType']
export type PagePublicationScheduleCollection = components['schemas']['PagePublicationScheduleCollection']
export type PagePublicationHistoryCollection = components['schemas']['PagePublicationHistoryCollection']

export async function listPagePublicationHistory(
  pageId: string,
  { limit, offset }: { limit: number; offset: number },
  signal?: AbortSignal,
): Promise<PagePublicationHistoryCollection> {
  const query = new URLSearchParams({ limit: String(limit), offset: String(offset) })
  const response = await apiFetch(`/api/v1/admin/pages/${encodeURIComponent(pageId)}/publication-history?${query}`, { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PagePublicationHistoryCollection
}

export async function listPagePublicationSchedules(
  { status, limit, offset }: { status?: PublicationSchedule['status']; limit: number; offset: number },
  signal?: AbortSignal,
): Promise<PagePublicationScheduleCollection> {
  const query = new URLSearchParams({ limit: String(limit), offset: String(offset) })
  if (status) query.set('status', status)
  const response = await apiFetch(`/api/v1/admin/page-publication-schedules?${query}`, { signal })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PagePublicationScheduleCollection
}

export async function getPublicationSchedule(target: PublicationTargetType, id: string, signal?: AbortSignal): Promise<PublicationSchedule | null> {
  const response = await apiFetch(scheduleUrl(target, id), { signal })
  if (response.status === 404) return null
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PublicationSchedule
}

export async function putPublicationSchedule(target: PublicationTargetType, id: string, sourceVersion: number, scheduledAt: string): Promise<PublicationSchedule> {
  const response = await apiFetch(scheduleUrl(target, id), {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ sourceVersion, scheduledAt }),
  })
  if (!response.ok) throw target === 'page' ? await readPagePublicationError(response) : new Error(await readApiError(response))
  return (await response.json()) as PublicationSchedule
}

export async function cancelPublicationSchedule(target: PublicationTargetType, id: string): Promise<PublicationSchedule> {
  const response = await apiFetch(scheduleUrl(target, id), { method: 'DELETE' })
  if (!response.ok) throw new Error(await readApiError(response))
  return (await response.json()) as PublicationSchedule
}

function scheduleUrl(target: PublicationTargetType, id: string): string {
  return `/api/v1/admin/${target === 'page' ? 'pages' : 'entries'}/${id}/schedule`
}
