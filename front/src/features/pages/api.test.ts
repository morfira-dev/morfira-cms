import { afterEach, describe, expect, it, vi } from 'vitest'
import { resetCsrfToken } from '../../api/http'
import { createPage, createPageRedirect, deletePage, deletePageRedirect, getPageRedirects, getPageRevisions, publishPage, restorePageRevision, unpublishPage, updatePage, type PageSummary, type PageUpdate } from './api'
import { publishPageReview, schedulePageReview } from './reviewsApi'
import { PageApprovalRequiredError } from '../publishing/pageApprovalError'
import { updateReusableSection, type ReusableSection, type UpdateReusableSectionResponse } from './catalogApi'
import { createPageTemplate, getPageTemplates, PageTemplateConflict, type PageTemplate } from './pageTemplatesApi'

const revision: PageUpdate = {
  title: 'Landing',
  slug: 'landing',
  blocks: [],
  seo: {
    title: 'Landing SEO',
    description: 'A focused description.',
    noIndex: false,
    openGraphImageAssetId: null,
  },
  layout: {
    theme: 'morfira',
    template: 'standard',
    headerNavigationCode: null,
    footerNavigationCode: null,
  },
  version: 1,
  locale: 'en',
  translationGroupId: '61ee498b-f19c-43a4-9961-aa32c9da3ec2',
}

const page: PageSummary = {
  id: '61ee498b-f19c-43a4-9961-aa32c9da3ec2',
  status: 'draft',
  createdAt: '2026-10-10T12:00:00+00:00',
  updatedAt: '2026-10-10T12:00:00+00:00',
  ...revision,
}

afterEach(() => {
  vi.unstubAllGlobals()
  resetCsrfToken()
})

describe('updatePage', () => {
  it('sends SEO settings in the optimistic revision payload', async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ ...page, version: 2 }), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)

    await updatePage(page.id, revision)

    const [, request] = fetchMock.mock.calls[1]
    expect(JSON.parse(String(request?.body))).toEqual(revision)
  })
})

describe('updateReusableSection', () => {
  it('supports ordinary, one-time and policy-controlled section saves', async () => {
    const section: ReusableSection = {
      id: '50aa783b-4c78-4257-aa4b-1027f7481e2f',
      name: 'Shared banner',
      version: 4,
      blocks: [{ id: '8f4ae836-5c49-40ae-8f4a-a0970706dc28', type: 'hero', data: { heading: 'Before' } }],
      locale: null,
      translationGroupId: '50aa783b-4c78-4257-aa4b-1027f7481e2f',
      createdAt: page.createdAt,
      updatedAt: page.updatedAt,
    }
    const blocks: ReusableSection['blocks'] = [
      { id: section.blocks[0].id, type: 'hero', data: { heading: 'After' } },
    ]
    const saved = { ...section, blocks, version: 5 }
    const synchronized = {
      ...saved,
      version: 6,
      draftSync: {
        items: [{ pageId: '43298fae-49a1-43cc-a6aa-64b611b98d0a', version: 3, status: 'updated' }],
        hasMore: true,
      },
    } satisfies UpdateReusableSectionResponse
    const enabled = { ...synchronized, version: 7, autoSyncLinkedDrafts: true }
    const disabled = { ...saved, version: 8 }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(saved))
      .mockResolvedValueOnce(Response.json(synchronized))
      .mockResolvedValueOnce(Response.json(enabled))
      .mockResolvedValueOnce(Response.json(disabled))
    vi.stubGlobal('fetch', fetchMock)

    await expect(updateReusableSection(section, blocks)).resolves.toEqual(saved)
    await expect(updateReusableSection(saved, blocks, controller.signal, {
      syncLinkedDrafts: { mode: 'once', excludePageId: page.id },
    })).resolves.toEqual(synchronized)
    await expect(updateReusableSection(synchronized, blocks, controller.signal, {
      autoSyncLinkedDrafts: true,
      syncLinkedDrafts: { mode: 'inherit', excludePageId: page.id },
    })).resolves.toEqual(enabled)
    await expect(updateReusableSection(enabled, blocks, controller.signal, {
      autoSyncLinkedDrafts: false,
      syncLinkedDrafts: { mode: 'inherit', excludePageId: page.id },
    })).resolves.toEqual(disabled)

    const [standardUrl, standardRequest] = fetchMock.mock.calls[1]
    const [syncUrl, syncRequest] = fetchMock.mock.calls[2]
    expect(standardUrl).toBe(`/api/v1/admin/sections/${section.id}`)
    expect(syncUrl).toBe(standardUrl)
    expect(JSON.parse(String(standardRequest?.body))).toEqual({ name: section.name, version: 4, blocks })
    expect(JSON.parse(String(syncRequest?.body))).toEqual({
      name: section.name, version: 5, blocks, syncLinkedDrafts: { mode: 'once', excludePageId: page.id },
    })
    expect(JSON.parse(String(fetchMock.mock.calls[3][1]?.body))).toEqual({
      name: section.name, version: 6, blocks, autoSyncLinkedDrafts: true,
      syncLinkedDrafts: { mode: 'inherit', excludePageId: page.id },
    })
    expect(JSON.parse(String(fetchMock.mock.calls[4][1]?.body))).toEqual({
      name: section.name, version: 7, blocks, autoSyncLinkedDrafts: false,
      syncLinkedDrafts: { mode: 'inherit', excludePageId: page.id },
    })
    expect(syncRequest).toMatchObject({ method: 'PUT', signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(syncRequest?.headers).get('X-CSRF-Token')).toBe('csrf-token')
  })
})

describe('createPage', () => {
  it('sends locale and translation group metadata', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify(page), { status: 201 }))
    vi.stubGlobal('fetch', fetchMock)

    await createPage('Landing', 'landing', 'ru-RU', page.translationGroupId)

    expect(JSON.parse(String(fetchMock.mock.calls[1][1]?.body))).toEqual({ title: 'Landing', slug: 'landing', locale: 'ru-RU', translationGroupId: page.translationGroupId })
  })

  it('sends the selected template while preserving the supplied page identity fields', async () => {
    const templateId = '21ee498b-f19c-43a4-9961-aa32c9da3ec2'
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(page, { status: 201 }))
    vi.stubGlobal('fetch', fetchMock)

    await createPage('Configured draft', 'configured-draft', 'ru-RU', page.translationGroupId, templateId)

    expect(JSON.parse(String(fetchMock.mock.calls[1][1]?.body))).toEqual({
      title: 'Configured draft', slug: 'configured-draft', locale: 'ru-RU', translationGroupId: page.translationGroupId, templateId,
    })
  })
})

describe('page template API', () => {
  it('loads template descriptors and captures the exact saved source revision with CSRF', async () => {
    const template: PageTemplate = {
      id: '21ee498b-f19c-43a4-9961-aa32c9da3ec2',
      name: 'Landing starter',
      sourceLocale: 'en',
      blockCount: 2,
      layout: { theme: 'morfira', template: 'standard' },
      createdAt: page.createdAt,
    }
    const request = { name: template.name, sourcePageId: page.id, sourceVersion: 3 }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ items: [template] }))
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(template, { status: 201 }))
      .mockResolvedValueOnce(Response.json({ error: 'The draft changed.' }, { status: 409 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getPageTemplates(controller.signal)).resolves.toEqual([template])
    const [listUrl, listRequest] = fetchMock.mock.calls[0]
    expect(listUrl).toBe('/api/v1/admin/page-templates')
    expect(listRequest).toMatchObject({ signal: controller.signal, credentials: 'same-origin' })
    expect(new Headers(listRequest?.headers).get('X-CSRF-Token')).toBeNull()
    await expect(createPageTemplate(request, controller.signal)).resolves.toEqual(template)
    const [captureUrl, captureRequest] = fetchMock.mock.calls[2]
    expect(captureUrl).toBe(listUrl)
    expect(captureRequest).toMatchObject({ method: 'POST', signal: controller.signal })
    expect(new Headers(captureRequest?.headers).get('X-CSRF-Token')).toBe('csrf-token')
    expect(JSON.parse(String(captureRequest?.body))).toEqual(request)
    await expect(createPageTemplate(request)).rejects.toBeInstanceOf(PageTemplateConflict)
  })
})

describe('getPageRedirects', () => {
  it('loads permanent redirect history without requesting a CSRF token', async () => {
    const redirects = [{ sourceSlug: 'old-landing', targetSlug: 'landing' }]
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValueOnce(
      new Response(JSON.stringify({ items: redirects }), { status: 200 }),
    )
    vi.stubGlobal('fetch', fetchMock)

    await expect(getPageRedirects(page.id)).resolves.toEqual(redirects)

    expect(fetchMock).toHaveBeenCalledTimes(1)
    expect(fetchMock.mock.calls[0][0]).toBe(`/api/v1/admin/pages/${page.id}/redirects`)
  })
})

describe('manual page redirects', () => {
  it('creates a permanent redirect for the active page', async () => {
    const redirect = { sourceSlug: 'old-landing', targetSlug: 'landing' }
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify(redirect), { status: 201 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(createPageRedirect(page.id, redirect.sourceSlug)).resolves.toEqual(redirect)

    expect(fetchMock.mock.calls[1][0]).toBe(`/api/v1/admin/pages/${page.id}/redirects`)
    expect(JSON.parse(String(fetchMock.mock.calls[1][1]?.body))).toEqual({ sourceSlug: 'old-landing' })
  })

  it('deletes a permanent redirect by source slug', async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
    vi.stubGlobal('fetch', fetchMock)

    await deletePageRedirect(page.id, 'old-landing')

    expect(fetchMock.mock.calls[1][0]).toBe(`/api/v1/admin/pages/${page.id}/redirects/old-landing`)
    expect(fetchMock.mock.calls[1][1]?.method).toBe('DELETE')
  })
})

describe('unpublishPage', () => {
  it('uses an authenticated DELETE request', async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
    vi.stubGlobal('fetch', fetchMock)

    await unpublishPage(page.id)

    expect(fetchMock.mock.calls[1][0]).toBe(`/api/v1/admin/pages/${page.id}/publish`)
    expect(fetchMock.mock.calls[1][1]?.method).toBe('DELETE')
    expect(new Headers(fetchMock.mock.calls[1][1]?.headers).get('X-CSRF-Token')).toBe('csrf-token')
  })
})

describe('publishPage', () => {
  it('recognizes the approval policy conflict without masking other publication conflicts', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json({ error: 'Approval required.', code: 'page_approval_required' }, { status: 409 }))
      .mockResolvedValueOnce(Response.json({ error: 'The public slug is taken.' }, { status: 409 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(publishPage(page.id, page.version)).rejects.toBeInstanceOf(PageApprovalRequiredError)
    await expect(publishPage(page.id, page.version)).rejects.toThrow('The public slug is taken.')
  })
})

describe('publishPageReview', () => {
  it('publishes the stored review revision with a bodyless CSRF-protected request', async () => {
    const reviewId = '43298fae-49a1-43cc-a6aa-64b611b98d0a'
    const publication = {
      snapshotId: '70aa783b-4c78-4257-aa4b-1027f7481e2f',
      pageId: page.id,
      sourceRevision: 2,
      url: '/landing',
    }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(publication))
    vi.stubGlobal('fetch', fetchMock)

    await expect(publishPageReview(reviewId, controller.signal)).resolves.toEqual(publication)

    expect(fetchMock).toHaveBeenCalledTimes(2)
    const [url, request] = fetchMock.mock.calls[1]
    expect(url).toBe(`/api/v1/admin/page-reviews/${reviewId}/publish`)
    expect(request).toMatchObject({ method: 'POST', signal: controller.signal, credentials: 'same-origin' })
    expect(request?.body).toBeUndefined()
    expect(new Headers(request?.headers).get('X-CSRF-Token')).toBe('csrf-token')
  })

  it('preserves publication conflict details', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json({ error: 'A newer revision is already published.' }, { status: 409 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(publishPageReview('43298fae-49a1-43cc-a6aa-64b611b98d0a')).rejects.toMatchObject({
      message: 'A newer revision is already published.',
      status: 409,
    })
  })
})

describe('schedulePageReview', () => {
  it('sends only the scheduled time with CSRF and preserves the bound review in the response', async () => {
    const pageReviewId = '43298fae-49a1-43cc-a6aa-64b611b98d0a'
    const scheduledAt = '2026-12-01T09:00:00.000Z'
    const schedule = {
      id: '70aa783b-4c78-4257-aa4b-1027f7481e2f',
      targetType: 'page',
      targetId: page.id,
      sourceVersion: 2,
      status: 'pending',
      scheduledAt,
      pageReviewId,
    }
    const controller = new AbortController()
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(Response.json({ token: 'csrf-token' }))
      .mockResolvedValueOnce(Response.json(schedule))
    vi.stubGlobal('fetch', fetchMock)

    await expect(schedulePageReview(pageReviewId, scheduledAt, controller.signal)).resolves.toEqual(schedule)

    expect(fetchMock).toHaveBeenCalledTimes(2)
    const [url, request] = fetchMock.mock.calls[1]
    expect(url).toBe(`/api/v1/admin/page-reviews/${pageReviewId}/schedule`)
    expect(request).toMatchObject({ method: 'PUT', signal: controller.signal, credentials: 'same-origin' })
    expect(JSON.parse(String(request?.body))).toEqual({ scheduledAt })
    expect(new Headers(request?.headers).get('X-CSRF-Token')).toBe('csrf-token')
  })
})

describe('deletePage', () => {
  it('uses an authenticated DELETE request for the draft resource', async () => {
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
    vi.stubGlobal('fetch', fetchMock)

    await deletePage(page.id)

    expect(fetchMock.mock.calls[1][0]).toBe(`/api/v1/admin/pages/${page.id}`)
    expect(fetchMock.mock.calls[1][1]?.method).toBe('DELETE')
  })
})

describe('page revision history', () => {
  it('lists history and restores with the current optimistic version', async () => {
    const history = [{ revision: 1, title: 'Landing', slug: 'landing', blocks: [], seo: revision.seo, createdAt: page.createdAt }]
    const fetchMock = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({ items: history }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ token: 'csrf' }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ ...page, version: 2 }), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getPageRevisions(page.id)).resolves.toEqual(history)
    await restorePageRevision(page.id, 1, page.version)

    expect(fetchMock.mock.calls[2][0]).toBe(`/api/v1/admin/pages/${page.id}/revisions/1/restore`)
    expect(JSON.parse(String(fetchMock.mock.calls[2][1]?.body))).toEqual({ version: 1 })
  })
})
