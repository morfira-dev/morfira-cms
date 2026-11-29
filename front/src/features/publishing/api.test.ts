import { afterEach, describe, expect, it, vi } from 'vitest'
import { resetCsrfToken } from '../../api/http'
import { getPublicationSchedule, listPagePublicationHistory, listPagePublicationSchedules, putPublicationSchedule, type PagePublicationHistoryCollection } from './api'
import { PageApprovalRequiredError } from './pageApprovalError'

afterEach(() => {
  vi.unstubAllGlobals()
  resetCsrfToken()
})

describe('publication schedule API', () => {
  it('lists schedules with status and paging, omitting the status for all schedules', async () => {
    const pending = { items: [], hasMore: false }
    const listed = { items: [{ targetType: 'page', status: 'cancelled', sourceVersion: 3 }], hasMore: true }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json(pending))
      .mockResolvedValueOnce(Response.json(listed))
    vi.stubGlobal('fetch', fetchMock)

    await expect(listPagePublicationSchedules({ status: 'pending', limit: 25, offset: 0 }, controller.signal))
      .resolves.toEqual(pending)
    await expect(listPagePublicationSchedules({ limit: 25, offset: 25 })).resolves.toEqual(listed)

    expect(fetchMock).toHaveBeenCalledTimes(2)
    const [pendingUrl, pendingRequest] = fetchMock.mock.calls[0]
    const pendingQuery = new URL(String(pendingUrl), 'https://morfira.test')
    expect(pendingQuery.pathname).toBe('/api/v1/admin/page-publication-schedules')
    expect(Object.fromEntries(pendingQuery.searchParams)).toEqual({ status: 'pending', limit: '25', offset: '0' })
    expect(pendingRequest?.signal).toBe(controller.signal)
    const allQuery = new URL(String(fetchMock.mock.calls[1][0]), 'https://morfira.test')
    expect(Object.fromEntries(allQuery.searchParams)).toEqual({ limit: '25', offset: '25' })
  })

  it('maps a missing schedule to null', async () => {
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValueOnce(new Response('', { status: 404 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getPublicationSchedule('page', 'page-id')).resolves.toBeNull()
    expect(fetchMock.mock.calls[0][0]).toBe('/api/v1/admin/pages/page-id/schedule')
  })

  it('sends an exact entry version and UTC timestamp with CSRF protection', async () => {
    const schedule = {
      id: '11111111-1111-4111-8111-111111111111',
      targetType: 'entry' as const,
      targetId: '22222222-2222-4222-8222-222222222222',
      sourceVersion: 3,
      scheduledAt: '2026-10-13T09:00:00.000Z',
      status: 'pending' as const,
      failureReason: null,
      createdAt: '2026-10-12T09:00:00.000Z',
      updatedAt: '2026-10-12T09:00:00.000Z',
    }
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify(schedule), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(putPublicationSchedule('entry', schedule.targetId, 3, schedule.scheduledAt)).resolves.toEqual(schedule)
    expect(JSON.parse(String(fetchMock.mock.calls[1][1]?.body))).toEqual({ sourceVersion: 3, scheduledAt: schedule.scheduledAt })
  })

  it('recognizes a rejected page schedule when the saved revision needs approval', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf' }))
      .mockResolvedValueOnce(Response.json({ error: 'Approval required.', code: 'page_approval_required' }, { status: 409 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(putPublicationSchedule('page', 'page-id', 3, '2026-10-13T09:00:00.000Z'))
      .rejects.toBeInstanceOf(PageApprovalRequiredError)
  })
})

describe('page publication history API', () => {
  it('fetches the requested page of historical snapshots with the supplied abort signal', async () => {
    const pageId = '22222222-2222-4222-8222-222222222222'
    const history = {
      items: [{
        snapshotId: '11111111-1111-4111-8111-111111111111',
        sourceRevision: 3,
        title: 'Previous title',
        locale: 'en',
        url: '/previous',
        publishedAt: '2026-11-24T09:00:00Z',
        active: false,
      }],
      hasMore: false,
    } satisfies PagePublicationHistoryCollection
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValueOnce(Response.json(history))
    vi.stubGlobal('fetch', fetchMock)

    await expect(listPagePublicationHistory(pageId, { limit: 25, offset: 25 }, controller.signal))
      .resolves.toEqual(history)

    expect(fetchMock).toHaveBeenCalledTimes(1)
    const [url, request] = fetchMock.mock.calls[0]
    expect(url).toBe(`/api/v1/admin/pages/${pageId}/publication-history?limit=25&offset=25`)
    expect(request).toMatchObject({ signal: controller.signal, credentials: 'same-origin' })
  })
})
