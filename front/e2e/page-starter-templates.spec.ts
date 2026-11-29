import { randomUUID } from 'node:crypto'
import { expect, test, type APIRequestContext } from '@playwright/test'
import type { components } from '../src/api/schema'

const owner = { email: 'owner@morfira.test', password: 'Morfira-beta-2026!' }
const pagesPath = '/api/v1/admin/pages'
const templatesPath = '/api/v1/admin/page-templates'

async function csrfHeaders(api: APIRequestContext) {
  const response = await api.get('/api/v1/auth/csrf')
  expect(response.status()).toBe(200)
  const { token } = await response.json() as components['schemas']['CsrfToken']
  return { 'X-CSRF-Token': token }
}

async function signIn(api: APIRequestContext, credentials: { email: string; password: string }) {
  const response = await api.post('/api/v1/auth/login', { headers: await csrfHeaders(api), data: credentials })
  expect(response.status()).toBe(200)
  return await response.json() as components['schemas']['AuthenticatedUser']
}

test('editors create a private starter draft from a saved page template', async ({ browser, page, request }) => {
  test.setTimeout(60_000)
  const suffix = randomUUID().slice(0, 8)
  const editor = { email: `starter-${suffix}@morfira.test`, password: randomUUID() }
  const ownerContext = await browser.newContext()
  try {
    const api = ownerContext.request
    const status = await api.get('/api/v1/setup')
    expect(status.status()).toBe(200)
    const { required } = await status.json() as components['schemas']['SetupStatus']
    if (required) {
      const setup = await api.post('/api/v1/setup', { headers: await csrfHeaders(api), data: owner })
      expect(setup.status()).toBe(201)
    }
    await signIn(api, owner)
    const createEditor = await api.post('/api/v1/admin/users', {
      headers: await csrfHeaders(api), data: { ...editor, role: 'editor' },
    })
    expect(createEditor.status()).toBe(201)
  } finally {
    await ownerContext.close()
  }

  const user = await signIn(page.request, editor)
  expect(user.roles).toEqual(['ROLE_EDITOR'])
  const headers = await csrfHeaders(page.request)
  const sourceSlug = `template-source-${suffix}`
  const targetSlug = `template-draft-${suffix}`
  const navigationCode = `template-nav-${suffix}`
  const templateName = `Starter canvas ${suffix}`
  const heading = 'Original starter introduction'

  const navigation = await page.request.post('/api/v1/admin/navigation', {
    headers,
    data: { code: navigationCode, name: 'Starter fixture menu', items: [] },
  })
  expect(navigation.status()).toBe(201)
  const createdSource = await page.request.post(pagesPath, {
    headers, data: { title: 'Starter source page', slug: sourceSlug, locale: 'en' },
  })
  expect(createdSource.status()).toBe(201)
  const source = await createdSource.json() as components['schemas']['Page']
  const sourcePath = `${pagesPath}/${source.id}`
  const saved = await page.request.put(sourcePath, {
    headers,
    data: {
      title: source.title,
      slug: source.slug,
      locale: source.locale,
      version: source.version,
      translationGroupId: source.translationGroupId,
      seo: { ...source.seo, title: 'Source-specific SEO' },
      layout: { theme: 'atelier', template: 'showcase', headerNavigationCode: navigationCode, footerNavigationCode: navigationCode },
      blocks: [
        { id: randomUUID(), type: 'hero', data: { heading, text: 'Hero support from the starter' } },
        { id: randomUUID(), type: 'richText', data: { content: '<p>Starter article body</p>' } },
      ],
    } satisfies components['schemas']['UpdatePageRequest'],
  })
  expect(saved.status()).toBe(200)
  const savedSource = await saved.json() as components['schemas']['Page']
  const published = await page.request.post(`${sourcePath}/publish`, {
    headers, data: { version: savedSource.version },
  })
  expect(published.status()).toBe(200)
  const baselineApi = await request.get(`/api/v1/content/pages/${sourceSlug}`)
  expect(baselineApi.status()).toBe(200)
  const sourceSnapshot = await baselineApi.json() as components['schemas']['PublishedPage']
  expect(sourceSnapshot.sourceRevision).toBe(savedSource.version)

  await page.goto(`/admin/pages?draft=${source.id}`)
  const capture = page.getByRole('button', { name: 'Save as page template', exact: true })
  await expect(capture).toBeEnabled()
  await page.getByRole('textbox', { name: 'Heading', exact: true }).fill('Unsaved changes must not become a template')
  await expect(capture).toBeDisabled()
  await page.reload()
  await capture.click()
  const saveDialog = page.getByRole('dialog', { name: 'Save as page template', exact: true })
  await saveDialog.getByRole('textbox', { name: 'Template name', exact: true }).fill(templateName)
  const [captured] = await Promise.all([
    page.waitForResponse((response) => new URL(response.url()).pathname === templatesPath && response.request().method() === 'POST'),
    saveDialog.getByRole('button', { name: 'Save template', exact: true }).click(),
  ])
  expect(captured.status()).toBe(201)
  expect(captured.request().postDataJSON()).toEqual({ name: templateName, sourcePageId: source.id, sourceVersion: savedSource.version })
  const template = await captured.json() as components['schemas']['PageTemplate']
  expect(template).toMatchObject({
    name: templateName,
    sourceLocale: 'en',
    blockCount: 2,
    layout: { theme: 'atelier', template: 'showcase' },
  })
  await expect(page.getByText(`Page template “${templateName}” was saved.`, { exact: true })).toBeVisible()

  const stale = await page.request.post(templatesPath, {
    headers, data: { name: `Stale ${suffix}`, sourcePageId: source.id, sourceVersion: source.version },
  })
  expect(stale.status()).toBe(409)

  let templateReads = 0
  page.on('request', (started) => {
    if (started.method() === 'GET' && new URL(started.url()).pathname === templatesPath) templateReads += 1
  })
  await page.goto('/admin/pages')
  const choose = page.getByRole('button', { name: 'Choose page template', exact: true })
  await expect(choose).toBeVisible()
  await page.waitForLoadState('networkidle')
  expect(templateReads).toBe(0)
  await choose.click()
  const picker = page.getByRole('dialog', { name: 'Page templates', exact: true })
  const starter = picker.getByRole('row').filter({ hasText: templateName })
  await starter.getByRole('button', { name: 'Use template', exact: true }).click()
  await expect(page.getByText(`Page template: ${templateName}`, { exact: true })).toBeVisible()
  expect(templateReads).toBe(1)

  const title = 'Draft from starter template'
  await page.getByRole('textbox', { name: 'Title', exact: true }).fill(title)
  await page.getByRole('textbox', { name: 'Slug', exact: true }).fill(targetSlug)
  const [created] = await Promise.all([
    page.waitForResponse((response) => new URL(response.url()).pathname === pagesPath && response.request().method() === 'POST'),
    page.getByRole('button', { name: 'Create draft', exact: true }).click(),
  ])
  expect(created.status()).toBe(201)
  expect(created.request().postDataJSON()).toMatchObject({ title, slug: targetSlug, templateId: template.id })
  const draft = await created.json() as components['schemas']['Page']
  expect(draft).toMatchObject({
    title,
    slug: targetSlug,
    version: 1,
    layout: { theme: 'atelier', template: 'showcase', headerNavigationCode: null, footerNavigationCode: null },
    seo: { title: '' },
  })
  const withoutIds = (blocks: components['schemas']['Page']['blocks']) => blocks.map(({ type, data }) => ({ type, data }))
  expect(withoutIds(draft.blocks)).toEqual(withoutIds(savedSource.blocks))
  expect(new Set(draft.blocks.map(({ id }) => id)).size).toBe(savedSource.blocks.length)
  const sourceBlockIds = new Set(savedSource.blocks.map(({ id }) => id))
  expect(draft.blocks.every(({ id }) => !sourceBlockIds.has(id))).toBe(true)
  expect(draft.translationGroupId).not.toBe(savedSource.translationGroupId)
  await page.goto(`/admin/pages?draft=${draft.id}`)
  await expect(page.getByRole('textbox', { name: 'Heading', exact: true })).toHaveValue(heading)

  const [sourceRead, oldPublicHtml, oldPublicApi, newPublicHtml, newPublicApi] = await Promise.all([
    page.request.get(sourcePath),
    request.get(`/${sourceSlug}`),
    request.get(`/api/v1/content/pages/${sourceSlug}`),
    request.get(`/${targetSlug}`),
    request.get(`/api/v1/content/pages/${targetSlug}`),
  ])
  expect(sourceRead.status()).toBe(200)
  await expect(sourceRead.json()).resolves.toEqual(savedSource)
  expect(oldPublicHtml.status()).toBe(200)
  expect(await oldPublicHtml.text()).toContain(heading)
  expect(oldPublicApi.status()).toBe(200)
  await expect(oldPublicApi.json()).resolves.toEqual(sourceSnapshot)
  expect(newPublicHtml.status()).toBe(404)
  expect(newPublicApi.status()).toBe(404)
})
