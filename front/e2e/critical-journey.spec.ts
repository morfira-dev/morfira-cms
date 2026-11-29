import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test, type Locator, type Request as BrowserRequest } from '@playwright/test'
import type { components } from '../src/api/schema'

test.setTimeout(120_000)

test('owner creates, edits and publishes a page through the production surface', async ({ browser, page, request }) => {
  const ownerEmail = 'owner@morfira.test'
  const ownerPassword = 'Morfira-beta-2026!'
  const themeInstallPath = '/api/v1/admin/themes/install'
  const themeManifest = {
    formatVersion: 1,
    id: 'harbor-night',
    name: 'Harbor Night',
    version: '1.0.0',
    palette: { background: '#13273b', surface: '#21496c', text: '#ffffff', accent: '#ff9364' },
  }
  await page.goto('/admin')

  await expect(page.getByRole('heading', { name: 'Create the CMS owner' })).toBeVisible()
  await page.getByRole('button', { name: 'Russian' }).click()
  await expect(page.getByRole('heading', { name: 'Создание владельца CMS' })).toBeVisible()
  await page.getByLabel('Электронная почта').fill(ownerEmail)
  await page.locator('input[type="password"]').first().fill(ownerPassword)
  await page.getByLabel('Подтвердите пароль').fill(ownerPassword)
  const [loginResponse] = await Promise.all([
    page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/login') && response.request().method() === 'POST'),
    page.getByRole('button', { name: 'Создать владельца' }).click(),
  ])
  expect(loginResponse.ok()).toBeTruthy()

  await expect(page.getByText(ownerEmail)).toBeVisible()
  await page.getByRole('button', { name: 'Interface language' }).click()
  await expect(page.getByRole('link', { name: 'Страницы' })).toBeVisible()
  await page.reload()
  await expect(page.getByRole('link', { name: 'Страницы' })).toBeVisible()
  await page.getByRole('link', { name: 'Страницы' }).click()
  await expect(page.getByRole('heading', { name: 'Страницы' })).toBeVisible()

  await page.getByRole('textbox', { name: 'Заголовок' }).fill('Beta home')
  await page.getByRole('textbox', { name: 'Slug' }).fill('beta-home')
  await page.getByRole('button', { name: 'Создать черновик' }).click()
  await expect(page.getByRole('cell', { name: 'Beta home' })).toBeVisible()

  await page.getByRole('row', { name: /Beta home/ }).getByRole('button', { name: 'Изменить' }).click()
  await page.getByLabel('Тема').click()
  await page.getByRole('option', { name: 'Atelier' }).click()
  await page.getByRole('button', { name: 'Добавить Hero' }).click()
  await page.getByLabel('Заголовок блока').fill('Morfira beta is live')
  await page.getByLabel('Сохранить текущий холст как').fill('Launch hero')
  await page.getByRole('button', { name: 'Сохранить секцию' }).click()
  await expect(page.getByText('Повторно используемая секция создана.')).toBeVisible()
  await page.getByRole('button', { name: 'Добавить RichText' }).click()
  const pageRichText = page.getByRole('textbox', { name: 'Содержимое форматированного текста' })
  await expect(pageRichText).toHaveClass(/\bmw-content\b/)
  await expect(pageRichText).toHaveText('Start writing useful content.')
  await pageRichText.click()
  await pageRichText.press('ControlOrMeta+a')
  await pageRichText.evaluate((target) => {
    const clipboardData = new DataTransfer()
    clipboardData.setData('text/html', '<p>Styled page copy</p>')
    target.dispatchEvent(new ClipboardEvent('paste', { bubbles: true, cancelable: true, clipboardData }))
  })
  await expect(pageRichText).toHaveText('Styled page copy')
  await pageRichText.press('ControlOrMeta+a')
  await pageRichText.press('ControlOrMeta+i')
  await expect(pageRichText.locator('em')).toHaveText('Styled page copy')
  await pageRichText.press('End')
  await pageRichText.press('Enter')
  const editorToolbar = page.getByRole('toolbar').filter({
    has: page.getByRole('button', { name: 'Вставить таблицу', exact: true }),
  })
  await expect(editorToolbar.getByRole('button', { name: 'Поиск и замена', exact: true })).toBeVisible()
  await editorToolbar.getByRole('button', { name: 'Вставить таблицу', exact: true }).click()
  const tablePanel = page.getByRole('form', { name: 'Вставить таблицу', exact: true })
  await tablePanel.getByLabel('Строки таблицы', { exact: true }).fill('2')
  await tablePanel.getByLabel('Столбцы таблицы', { exact: true }).fill('2')
  await tablePanel.getByRole('button', { name: 'Вставить таблицу', exact: true }).click()
  const table = pageRichText.locator('table')
  await expect(table.locator('tr')).toHaveCount(2)
  await expect(table.locator('td')).toHaveCount(4)
  await table.locator('td').first().click()
  await page.keyboard.insertText('Editor table cell')
  await expect(table.locator('td').first()).toHaveText('Editor table cell')
  await page.getByRole('button', { name: 'Сохранить ревизию' }).click()
  await expect(page.getByText('Ревизия черновика 2')).toBeVisible()
  await page.reload()
  await page.getByRole('row', { name: /Beta home/ }).getByRole('button', { name: 'Изменить' }).click()
  await expect(pageRichText.locator('em')).toHaveText('Styled page copy')
  await expect(table.locator('td')).toHaveCount(4)
  await expect(table.locator('td').first()).toHaveText('Editor table cell')
  const publicPagePath = '/beta-home'
  const headlessPagePath = '/api/v1/content/pages/beta-home'
  expect((await request.get(publicPagePath)).status()).toBe(404)
  expect((await request.get(headlessPagePath)).status()).toBe(404)
  await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
  await expect(page.getByText(/Ревизия 2 опубликована/)).toBeVisible()

  const publicPage = await request.get(publicPagePath)
  expect(publicPage.status()).toBe(200)
  const publicPageHtml = await publicPage.text()
  expect(publicPageHtml).toContain('Morfira beta is live')
  expect(publicPageHtml).toContain('<em>Styled page copy</em>')
  const publishedTable = /<table\b[\s\S]*?Editor table cell[\s\S]*?<\/table>/
  expect(publicPageHtml).toMatch(publishedTable)

  const headlessPage = await request.get(headlessPagePath)
  expect(headlessPage.status()).toBe(200)
  await expect(headlessPage.json()).resolves.toMatchObject({
    slug: 'beta-home', locale: 'en', sourceRevision: 2, layout: { theme: 'atelier', template: 'editorial' },
    blocks: expect.arrayContaining([expect.objectContaining({
      type: 'richText', data: { content: expect.stringMatching(publishedTable) },
    })]),
  })

  const updatedHero = 'Morfira beta has an updated heading'
  await page.getByLabel('Заголовок блока').fill(updatedHero)
  await page.getByRole('button', { name: 'Сохранить ревизию' }).click()
  await expect(page.getByText('Ревизия черновика 3')).toBeVisible()
  const unchangedPublicPage = await request.get(publicPagePath)
  expect(unchangedPublicPage.status()).toBe(200)
  const unchangedPublicHtml = await unchangedPublicPage.text()
  expect(unchangedPublicHtml).toContain('Morfira beta is live')
  expect(unchangedPublicHtml).not.toContain(updatedHero)
  const unchangedHeadlessPage = await request.get(headlessPagePath)
  expect(unchangedHeadlessPage.status()).toBe(200)
  await expect(unchangedHeadlessPage.json()).resolves.toMatchObject({
    sourceRevision: 2,
    blocks: expect.arrayContaining([expect.objectContaining({
      type: 'hero', data: expect.objectContaining({ heading: 'Morfira beta is live' }),
    })]),
  })
  await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
  await expect(page.getByText(/Ревизия 3 опубликована/)).toBeVisible()

  const secondBrowser = await browser.newContext()
  try {
    const secondPage = await secondBrowser.newPage()
    await secondPage.goto(publicPagePath)
    await expect(secondPage.getByRole('heading', { name: updatedHero })).toBeVisible()

    await secondPage.goto('/admin/')
    await expect(secondPage.getByRole('heading', { name: 'Welcome back' })).toBeVisible()
    await secondPage.getByLabel('Email').fill(ownerEmail)
    await secondPage.getByLabel('Password').fill(ownerPassword)
    await secondPage.getByRole('button', { name: 'Sign in', exact: true }).click()
    await expect(secondPage.getByRole('link', { name: 'Страницы', exact: true })).toBeVisible()

    await secondPage.goto(publicPagePath)
    await expect(secondPage.locator('html')).toHaveAttribute('lang', 'en')
    await expect(secondPage.getByRole('heading', { name: updatedHero })).toBeVisible()
  } finally {
    await secondBrowser.close()
  }
  const republishedHeadlessPage = await request.get(headlessPagePath)
  expect(republishedHeadlessPage.status()).toBe(200)
  await expect(republishedHeadlessPage.json()).resolves.toMatchObject({
    locale: 'en', sourceRevision: 3,
    blocks: expect.arrayContaining([expect.objectContaining({
      type: 'hero', data: expect.objectContaining({ heading: updatedHero }),
    })]),
  })

  await page.getByRole('textbox', { name: 'Заголовок' }).first().fill('Русская версия')
  await page.getByRole('textbox', { name: 'Slug' }).first().fill('russkaya-versiya')
  await page.getByLabel('Язык контента').first().fill('ru-RU')
  await page.getByLabel('Перевод страницы').click()
  await page.getByRole('option', { name: 'Beta home (en)' }).click()
  await page.getByRole('button', { name: 'Создать черновик' }).click()
  await page.getByRole('row', { name: /Русская версия/ }).getByRole('button', { name: 'Изменить' }).click()
  await page.getByText(/Launch hero · блоков: 1/).click()
  await page.getByLabel('Заголовок блока').fill('Morfira говорит по-русски')
  await page.getByRole('button', { name: 'Сохранить ревизию' }).click()
  await expect(page.getByText('Ревизия черновика 2')).toBeVisible()
  await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
  await expect(page.getByText(/Ревизия 2 опубликована/)).toBeVisible()

  const localizedPage = await request.get('/ru-RU/russkaya-versiya')
  expect(localizedPage.status()).toBe(200)
  expect(await localizedPage.text()).toContain('hreflang="en"')
  expect(await localizedPage.text()).toContain('Morfira говорит по-русски')

  const localizedApi = await request.get('/api/v1/content/pages/ru-RU/russkaya-versiya')
  expect(localizedApi.status()).toBe(200)
  await expect(localizedApi.json()).resolves.toMatchObject({ locale: 'ru-RU', url: '/ru-RU/russkaya-versiya' })

  await test.step('refreshes a linked section without changing its published snapshot', async () => {
    const name = 'Shared promotion'
    const originalHeading = 'Morfira говорит по-русски'
    const replacementHeading = 'Updated shared promotion'
    const independentHeading = 'Keep this page heading'
    const targetTitle = 'Linked section target'
    const targetSlug = 'linked-section-target'
    const sourceLibraryRow = page.getByRole('group', { name, exact: true })
    await page.getByLabel('Сохранить текущий холст как').fill(name)
    const [libraryCreate] = await Promise.all([
      page.waitForResponse((response) => response.url().endsWith('/api/v1/admin/sections')
        && response.request().method() === 'POST'),
      page.getByRole('button', { name: 'Сохранить секцию', exact: true }).click(),
    ])
    expect(libraryCreate.status()).toBe(201)
    const { id: sourceId } = await libraryCreate.json() as components['schemas']['ReusableSection']
    await expect(sourceLibraryRow).toBeVisible()

    const target = await page.context().newPage()
    try {
      const targetRow = target.getByRole('row', { name: new RegExp(targetTitle) })
      const placement = target.getByRole('group', { name: `Связанная секция: ${name}`, exact: true })
      const targetHeadings = target.getByLabel('Заголовок блока')
      const save = target.getByRole('button', { name: 'Сохранить ревизию', exact: true })
      const publish = target.getByRole('button', { name: 'Опубликовать', exact: true })
      const openTarget = () => targetRow.getByRole('button', { name: 'Изменить', exact: true }).click()

      async function expectSavedPlacement(version: number | null) {
        const response = await target.request.get('/api/v1/admin/pages')
        expect(response.status()).toBe(200)
        const { items } = await response.json() as components['schemas']['PageCollection']
        const draft = items.find((item) => item.slug === targetSlug)
        if (!draft) throw new Error('The linked section target draft is missing.')
        expect(draft.blocks).toHaveLength(2)
        if (version === null) {
          expect(draft.sectionLinks ?? []).toHaveLength(0)
          return
        }
        expect(draft.sectionLinks).toEqual([
          { sectionId: sourceId, version, blockIds: [draft.blocks[1].id] },
        ])
      }

      async function expectPublished(revision: number, heading: string, absentHeading: string) {
        const html = await request.get(`/${targetSlug}`)
        expect(html.status()).toBe(200)
        const body = await html.text()
        expect(body).toContain(independentHeading)
        expect(body).toContain(heading)
        expect(body).not.toContain(absentHeading)
        const api = await request.get(`/api/v1/content/pages/${targetSlug}`)
        expect(api.status()).toBe(200)
        const snapshot = await api.json()
        expect(snapshot).toMatchObject({
          sourceRevision: revision,
          blocks: [
            { type: 'hero', data: { heading: independentHeading } },
            { type: 'hero', data: { heading } },
          ],
        })
        expect(snapshot).not.toHaveProperty('sectionLinks')
      }

      await target.goto('/admin/pages')
      await target.getByRole('textbox', { name: 'Заголовок', exact: true }).fill(targetTitle)
      await target.getByRole('textbox', { name: 'Slug', exact: true }).fill(targetSlug)
      await target.getByRole('button', { name: 'Создать черновик', exact: true }).click()
      await openTarget()
      await target.getByRole('button', { name: 'Добавить Hero', exact: true }).click()
      await targetHeadings.first().fill(independentHeading)
      await target.getByRole('group', { name, exact: true })
        .getByRole('button', { name: 'Вставить связанную секцию', exact: true }).click()
      await expect(placement).toBeVisible()
      await expect(targetHeadings).toHaveCount(2)
      await expect(targetHeadings.nth(1)).toHaveValue(originalHeading)
      await save.click()
      await expect(target.getByText('Ревизия черновика 2', { exact: true })).toBeVisible()
      await target.reload()
      await openTarget()
      await expect(placement).toBeVisible()
      await expect(targetHeadings.nth(1)).toHaveValue(originalHeading)
      await expectSavedPlacement(1)
      await publish.click()
      await expect(target.getByText(/Ревизия 2 опубликована/)).toBeVisible()

      await page.getByLabel('Заголовок блока').fill(replacementHeading)
      page.once('dialog', (dialog) => dialog.accept())
      const [libraryUpdate] = await Promise.all([
        page.waitForResponse((response) => response.url().endsWith(`/api/v1/admin/sections/${sourceId}`)
          && response.request().method() === 'PUT'),
        sourceLibraryRow.getByRole('button', { name: 'Заменить секцию блоками страницы', exact: true }).click(),
      ])
      expect(libraryUpdate.ok()).toBeTruthy()
      await expect(libraryUpdate.json()).resolves.toMatchObject({ version: 2 })
      await expect(targetHeadings.nth(1)).toHaveValue(originalHeading)
      await expectPublished(2, originalHeading, replacementHeading)

      await placement.getByRole('button', { name: 'Проверить обновление секции', exact: true }).click()
      await target.getByRole('button', { name: 'Применить обновление секции', exact: true }).click()
      await expect(targetHeadings.first()).toHaveValue(independentHeading)
      await expect(targetHeadings.nth(1)).toHaveValue(replacementHeading)
      await expect(publish).toBeDisabled()
      await save.click()
      await expect(target.getByText('Ревизия черновика 3', { exact: true })).toBeVisible()
      await expectSavedPlacement(2)
      await expectPublished(2, originalHeading, replacementHeading)
      await publish.click()
      await expect(target.getByText(/Ревизия 3 опубликована/)).toBeVisible()
      await expectPublished(3, replacementHeading, originalHeading)

      await placement.getByRole('button', { name: 'Отвязать секцию', exact: true }).click()
      await expect(placement).toHaveCount(0)
      await expect(targetHeadings.nth(1)).toHaveValue(replacementHeading)
      await save.click()
      await expect(target.getByText('Ревизия черновика 4', { exact: true })).toBeVisible()
      await target.reload()
      await openTarget()
      await expect(targetHeadings.nth(1)).toHaveValue(replacementHeading)
      await expect(placement).toHaveCount(0)
      await expectSavedPlacement(null)

      target.once('dialog', (dialog) => dialog.accept())
      await target.getByText(`Ревизия 2 · ${targetTitle}`, { exact: true }).locator('xpath=../..')
        .getByRole('button', { name: 'Восстановить', exact: true }).click()
      await expect(target.getByText('Ревизия 2 восстановлена как ревизия 5.')).toBeVisible()
      await expect(placement).toBeVisible()
      await expect(targetHeadings.nth(1)).toHaveValue(originalHeading)
      await expectSavedPlacement(1)
      await expectPublished(3, replacementHeading, originalHeading)
    } finally {
      await target.close()
    }
  })

  await test.step('updates selected linked pages and reports a conflict without publishing', async () => {
    type Draft = components['schemas']['Page']
    const oldHeading = 'Morfira говорит по-русски'
    const newHeading = 'Updated shared promotion'
    const name = 'Shared promotion'
    const [catalog, csrf] = await Promise.all([
      page.request.get('/api/v1/admin/sections'),
      page.request.get('/api/v1/auth/csrf'),
    ])
    expect(catalog.status()).toBe(200)
    expect(csrf.status()).toBe(200)
    const { items: sections } = await catalog.json() as components['schemas']['ReusableSectionCollection']
    const section = sections.find((candidate) => candidate.name === name)
    if (!section) throw new Error('The shared promotion section is missing.')
    const { id: sectionId, version: sectionVersion } = section
    const { token } = await csrf.json() as components['schemas']['CsrfToken']
    const headers = { 'X-CSRF-Token': token }

    async function saveDraft(draft: Draft, changes: Partial<components['schemas']['UpdatePageRequest']>): Promise<Draft> {
      const { title, slug, version, blocks, seo, layout, locale, translationGroupId, sectionLinks } = draft
      const response = await page.request.put(`/api/v1/admin/pages/${draft.id}`, {
        headers,
        data: { title, slug, version, blocks, seo, layout, locale, translationGroupId, sectionLinks, ...changes },
      })
      expect(response.status()).toBe(200)
      return await response.json() as Draft
    }

    async function createLinkedDraft(title: string, slug: string) {
      const response = await page.request.post('/api/v1/admin/pages', { headers, data: { title, slug, locale: 'en' } })
      expect(response.status()).toBe(201)
      const draft = await response.json() as Draft
      const blockId = randomUUID()
      return saveDraft(draft, {
        blocks: [{ id: blockId, type: 'hero', data: { heading: oldHeading } }],
        sectionLinks: [{ sectionId, version: 1, blockIds: [blockId] }],
      })
    }

    async function getDraft(id: string): Promise<Draft> {
      const response = await page.request.get(`/api/v1/admin/pages/${id}`)
      expect(response.status()).toBe(200)
      return await response.json() as Draft
    }

    async function publishDraft(draft: Draft) {
      const response = await page.request.post(`/api/v1/admin/pages/${draft.id}/publish`, {
        headers, data: { version: draft.version },
      })
      expect(response.status()).toBe(200)
    }

    async function expectPublicVersion(draft: Draft, heading: string, absentHeading: string) {
      const [publicPage, publicApi] = await Promise.all([
        request.get(`/${draft.slug}`),
        request.get(`/api/v1/content/pages/${draft.slug}`),
      ])
      expect(publicPage.status()).toBe(200)
      expect(publicApi.status()).toBe(200)
      const html = await publicPage.text()
      expect(html).toContain(heading)
      expect(html).not.toContain(absentHeading)
      await expect(publicApi.json()).resolves.toMatchObject({
        sourceRevision: draft.version,
        blocks: [{ type: 'hero', data: { heading } }],
      })
    }

    const selected = await createLinkedDraft('Batch selected page', 'batch-selected-page')
    const unselected = await createLinkedDraft('Batch unselected page', 'batch-unselected-page')
    await publishDraft(selected)
    const pageList = await page.request.get('/api/v1/admin/pages')
    expect(pageList.status()).toBe(200)
    const { items } = await pageList.json() as components['schemas']['PageCollection']
    const concurrent = items.find((item) => item.slug === 'linked-section-target')
    if (!concurrent) throw new Error('The concurrency test draft is missing.')

    await page.getByRole('group', { name, exact: true })
      .getByRole('button', { name: 'Где используется', exact: true }).click()
    const usage = page.getByRole('dialog', { name: `Использование секции: ${name}`, exact: true })
    const selectDraft = (draft: Draft) => usage.getByRole('checkbox', { name: `Выбрать черновик «${draft.title}»`, exact: true })
    await selectDraft(selected).check()
    await selectDraft(concurrent).check()
    await expect(selectDraft(unselected)).not.toBeChecked()
    await usage.getByRole('button', { name: 'Проверить выбранные черновики', exact: true }).click()

    const concurrentEdit = await saveDraft(concurrent, { title: 'Concurrent title edit' })
    const [refresh] = await Promise.all([
      page.waitForResponse((response) => response.url().endsWith(`/api/v1/admin/sections/${sectionId}/refresh`)
        && response.request().method() === 'POST'),
      usage.getByRole('button', { name: 'Обновить выбранные черновики', exact: true }).click(),
    ])
    expect(refresh.status()).toBe(200)
    const submitted = refresh.request().postDataJSON() as components['schemas']['RefreshReusableSectionRequest']
    expect(submitted).toMatchObject({
      sectionVersion,
      pages: expect.arrayContaining([
        { pageId: selected.id, version: selected.version },
        { pageId: concurrent.id, version: concurrent.version },
      ]),
    })
    expect(submitted.pages).toHaveLength(2)
    const report = await refresh.json() as components['schemas']['RefreshReusableSectionReport']
    expect(report.items).toHaveLength(2)
    expect(report.items).toEqual(expect.arrayContaining([
      expect.objectContaining({ pageId: selected.id, status: 'updated', version: selected.version + 1 }),
      expect.objectContaining({ pageId: concurrent.id, status: 'conflict' }),
    ]))
    await expect(usage.getByRole('row').filter({ hasText: selected.title }).filter({ hasText: 'Обновлён' })).toBeVisible()
    await expect(usage.getByRole('row').filter({ hasText: 'Конфликт ревизии' })).toBeVisible()

    const updated = await getDraft(selected.id)
    expect(updated).toMatchObject({
      version: selected.version + 1,
      blocks: [{ type: 'hero', data: { heading: newHeading } }],
      sectionLinks: [{ sectionId, version: sectionVersion, blockIds: [updated.blocks[0].id] }],
    })
    await expect(getDraft(unselected.id)).resolves.toEqual(unselected)
    await expect(getDraft(concurrent.id)).resolves.toEqual(concurrentEdit)
    await expectPublicVersion(selected, oldHeading, newHeading)
    await publishDraft(updated)
    await expectPublicVersion(updated, newHeading, oldHeading)

    await test.step('saves a library section and syncs other linked drafts', async () => {
      const syncedHeading = 'Synced shared promotion'
      await publishDraft(unselected)
      const copy = await page.request.post('/api/v1/admin/pages', {
        headers,
        data: { title: 'Independent section copy', slug: 'independent-section-copy', locale: 'en' },
      })
      expect(copy.status()).toBe(201)
      const independent = await saveDraft(await copy.json() as Draft, {
        blocks: [{ id: randomUUID(), type: 'hero', data: { heading: oldHeading } }],
      })

      const source = await page.context().newPage()
      try {
        await source.goto(`/admin/pages?draft=${updated.id}`)
        const sourceHeading = source.getByRole('textbox', { name: 'Заголовок блока', exact: true })
        const publishSource = source.getByRole('button', { name: 'Опубликовать', exact: true })
        const sectionRow = source.getByRole('group', { name, exact: true })
        const sync = sectionRow.getByRole('button', { name: 'Сохранить секцию и обновить связанные черновики', exact: true })
        const replace = sectionRow.getByRole('button', { name: 'Заменить секцию блоками страницы', exact: true })
        const autoSync = sectionRow.getByLabel('Обновлять связанные черновики при сохранении секции', { exact: true })
        async function saveSectionFromCanvas(action: Locator) {
          source.once('dialog', (dialog) => dialog.accept())
          const [response] = await Promise.all([
            source.waitForResponse((candidate) => candidate.url().endsWith(`/api/v1/admin/sections/${sectionId}`)
              && candidate.request().method() === 'PUT'),
            action.click(),
          ])
          expect(response.status()).toBe(200)
          return response
        }
        await expect(sourceHeading).toHaveValue(newHeading)
        await sourceHeading.fill(syncedHeading)
        await expect(publishSource).toBeDisabled()
        await expect(autoSync).not.toBeChecked()
        const syncResponse = await saveSectionFromCanvas(sync)
        expect(syncResponse.request().postDataJSON()).toMatchObject({
          version: sectionVersion,
          syncLinkedDrafts: { mode: 'once', excludePageId: updated.id },
          blocks: [{ type: 'hero', data: { heading: syncedHeading } }],
        })
        await expect(syncResponse.json()).resolves.toMatchObject({
          id: sectionId,
          version: sectionVersion + 1,
          draftSync: {
            items: expect.arrayContaining([expect.objectContaining({
              pageId: unselected.id, status: 'updated', version: unselected.version + 1,
            })]),
            hasMore: false,
          },
        })
        await expect(source.getByText(/Связанные черновики: обновлено [1-9]\d*, пропущено \d+\./)).toBeVisible()
        await expect(sync).toBeEnabled()
        await expect(sourceHeading).toHaveValue(syncedHeading)
        await expect(publishSource).toBeDisabled()
        await expect(getDraft(updated.id)).resolves.toEqual(updated)
        await expect(getDraft(independent.id)).resolves.toEqual(independent)

        const syncedDraft = await getDraft(unselected.id)
        expect(syncedDraft).toMatchObject({
          version: unselected.version + 1,
          blocks: [{ type: 'hero', data: { heading: syncedHeading } }],
          sectionLinks: [{ sectionId, version: sectionVersion + 1, blockIds: [syncedDraft.blocks[0].id] }],
        })
        await expectPublicVersion(unselected, oldHeading, syncedHeading)
        await expectPublicVersion(updated, newHeading, syncedHeading)

        await test.step('persists automatic section synchronization and uses it on later ordinary saves', async () => {
          await expect(autoSync).not.toBeChecked()
          await autoSync.check()
          const enable = await saveSectionFromCanvas(replace)
          expect(enable.request().postDataJSON()).toMatchObject({
            autoSyncLinkedDrafts: true,
            syncLinkedDrafts: { mode: 'inherit', excludePageId: updated.id },
          })
          const enabled = await enable.json() as components['schemas']['UpdateReusableSectionResponse']
          expect(enabled).toMatchObject({ autoSyncLinkedDrafts: true })
          await expect(replace).toBeEnabled()
          const targetBeforeAutoSave = await getDraft(unselected.id)

          await source.reload()
          await expect(autoSync).toBeChecked()
          await expect(sourceHeading).toHaveValue(newHeading)
          const automaticHeading = 'Automatically synced shared promotion'
          await sourceHeading.fill(automaticHeading)
          const inherited = await saveSectionFromCanvas(replace)
          const inheritedPayload = inherited.request().postDataJSON()
          expect(inheritedPayload).toMatchObject({
            version: enabled.version,
            syncLinkedDrafts: { mode: 'inherit', excludePageId: updated.id },
            blocks: [{ type: 'hero', data: { heading: automaticHeading } }],
          })
          expect(inheritedPayload).not.toHaveProperty('autoSyncLinkedDrafts')
          const automaticallySaved = await inherited.json() as components['schemas']['UpdateReusableSectionResponse']
          expect(automaticallySaved).toMatchObject({
            version: enabled.version + 1,
            autoSyncLinkedDrafts: true,
            draftSync: {
              items: expect.arrayContaining([expect.objectContaining({
                pageId: unselected.id, status: 'updated', version: targetBeforeAutoSave.version + 1,
              })]),
              hasMore: false,
            },
          })
          await expect(replace).toBeEnabled()
          await expect(sourceHeading).toHaveValue(automaticHeading)
          await expect(publishSource).toBeDisabled()
          await expect(getDraft(updated.id)).resolves.toEqual(updated)
          await expect(getDraft(independent.id)).resolves.toEqual(independent)

          const automaticallySynced = await getDraft(unselected.id)
          expect(automaticallySynced).toMatchObject({
            version: targetBeforeAutoSave.version + 1,
            blocks: [{ type: 'hero', data: { heading: automaticHeading } }],
            sectionLinks: [{ sectionId, version: automaticallySaved.version, blockIds: [automaticallySynced.blocks[0].id] }],
          })
          await expectPublicVersion(unselected, oldHeading, automaticHeading)
          await expectPublicVersion(updated, newHeading, automaticHeading)

          await autoSync.uncheck()
          await sourceHeading.fill('Library-only heading after disabling synchronization')
          const disable = await saveSectionFromCanvas(replace)
          expect(disable.request().postDataJSON()).toMatchObject({
            autoSyncLinkedDrafts: false,
            syncLinkedDrafts: { mode: 'inherit', excludePageId: updated.id },
          })
          const disabled = await disable.json()
          expect(disabled).not.toHaveProperty('autoSyncLinkedDrafts')
          expect(disabled).not.toHaveProperty('draftSync')
          await expect(replace).toBeEnabled()
          await source.reload()
          await expect(autoSync).not.toBeChecked()
          await expect(getDraft(unselected.id)).resolves.toEqual(automaticallySynced)
        })
      } finally {
        await source.close()
      }
    })
  })

  await test.step('inserts and publishes the selected localized section variant', async () => {
    const englishName = 'English shared bonus'
    const russianName = 'Russian shared bonus'
    const targetTitle = 'Localized section target'
    const targetSlug = 'localized-section-target'
    const russianHeading = 'Morfira говорит по-русски'
    const readSectionCatalog = async () => {
      const response = await page.request.get('/api/v1/admin/sections')
      expect(response.status()).toBe(200)
      const { items } = await response.json() as components['schemas']['ReusableSectionCollection']
      return items
    }
    const openDraft = (title: string) => page.getByRole('row', { name: new RegExp(title) })
      .getByRole('button', { name: 'Изменить', exact: true }).click()
    const libraryRow = (name: string) => page.getByRole('group', { name, exact: true })
    const linkedButton = (name: string) => libraryRow(name)
      .getByRole('button', { name: 'Вставить связанную секцию', exact: true })
    const sectionName = page.getByLabel('Сохранить текущий холст как')
    const sectionLocale = page.getByRole('combobox', { name: 'Язык секции', exact: true })
    const saveSection = page.getByRole('button', { name: 'Сохранить секцию', exact: true })
    const useSectionLocale = async (locale: string) => {
      await sectionLocale.click()
      await page.getByRole('option', { name: locale, exact: true }).click()
    }
    const captureSection = async () => {
      const [response] = await Promise.all([
        page.waitForResponse((candidate) => candidate.url().endsWith('/api/v1/admin/sections')
          && candidate.request().method() === 'POST'),
        saveSection.click(),
      ])
      expect(response.status()).toBe(201)
      return await response.json() as components['schemas']['ReusableSection']
    }

    expect((await readSectionCatalog()).find((entry) => entry.name === 'Launch hero')).toMatchObject({ locale: null })
    await page.goto('/admin/pages')
    await openDraft('Beta home')
    await sectionName.fill(englishName)
    await useSectionLocale('en')
    const englishSection = await captureSection()
    expect(englishSection).toMatchObject({ version: 1, locale: 'en' })
    await expect(libraryRow(englishName)).toBeVisible()

    const englishHeading = 'Updated English shared bonus'
    await page.getByLabel('Заголовок блока').fill(englishHeading)
    page.once('dialog', (dialog) => dialog.accept())
    const [englishUpdate] = await Promise.all([
      page.waitForResponse((response) => response.url().endsWith(`/api/v1/admin/sections/${englishSection.id}`)
        && response.request().method() === 'PUT'),
      libraryRow(englishName).getByRole('button', { name: 'Заменить секцию блоками страницы', exact: true }).click(),
    ])
    expect(englishUpdate.status()).toBe(200)
    await expect(englishUpdate.json()).resolves.toMatchObject({
      version: 2, locale: 'en', translationGroupId: englishSection.translationGroupId,
    })

    await openDraft('Русская версия')
    await sectionName.fill(russianName)
    await useSectionLocale('ru-RU')
    await page.getByRole('combobox', { name: 'Перевод секции', exact: true }).click()
    await page.getByRole('option', { name: new RegExp(englishName) }).click()
    const russianSection = await captureSection()
    expect(russianSection).toMatchObject({
      version: 1, locale: 'ru-RU', translationGroupId: englishSection.translationGroupId,
    })
    expect(russianSection.id).not.toBe(englishSection.id)
    const csrf = await page.request.get('/api/v1/auth/csrf')
    expect(csrf.status()).toBe(200)
    const { token } = await csrf.json() as components['schemas']['CsrfToken']
    const duplicateLocale = await page.request.post('/api/v1/admin/sections', {
      headers: { 'X-CSRF-Token': token },
      data: {
        name: 'Conflicting Russian bonus', blocks: russianSection.blocks,
        locale: 'ru-RU', translationSourceId: englishSection.id,
      } satisfies components['schemas']['CreateReusableSectionRequest'],
    })
    expect(duplicateLocale.status()).toBe(409)

    await page.getByRole('textbox', { name: 'Заголовок', exact: true }).first().fill(targetTitle)
    await page.getByRole('textbox', { name: 'Slug', exact: true }).first().fill(targetSlug)
    await page.getByLabel('Язык контента').first().fill('ru-RU')
    await page.getByRole('button', { name: 'Создать черновик', exact: true }).click()
    await openDraft(targetTitle)
    await expect(linkedButton('Launch hero')).toBeEnabled()
    await expect(linkedButton(englishName)).toBeDisabled()
    await linkedButton(russianName).click()
    await expect(page.getByLabel('Заголовок блока')).toHaveValue(russianHeading)
    const [saved] = await Promise.all([
      page.waitForResponse((response) => /\/api\/v1\/admin\/pages\/[^/]+$/.test(response.url())
        && response.request().method() === 'PUT'),
      page.getByRole('button', { name: 'Сохранить ревизию', exact: true }).click(),
    ])
    expect(saved.status()).toBe(200)
    const savedDraft = await saved.json() as components['schemas']['Page']
    expect(savedDraft).toMatchObject({
      locale: 'ru-RU',
      version: 2,
      sectionLinks: [{ sectionId: russianSection.id, version: 1, blockIds: [savedDraft.blocks[0].id] }],
    })
    await page.getByRole('group', { name: `Связанная секция: ${russianName}` })
      .getByRole('button', { name: 'Проверить обновление секции', exact: true }).click()
    await expect(page.getByText('Здесь уже используется последняя версия секции.')).toBeVisible()
    const publishedPath = `/ru-RU/${targetSlug}`
    expect((await request.get(publishedPath)).status()).toBe(404)
    await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
    await expect(page.getByText(/Ревизия 2 опубликована/)).toBeVisible()
    const [html, api] = await Promise.all([
      request.get(publishedPath),
      request.get(`/api/v1/content/pages${publishedPath}`),
    ])
    expect(html.status()).toBe(200)
    const body = await html.text()
    expect(body).toContain(russianHeading)
    expect(body).not.toContain(englishHeading)
    expect(api.status()).toBe(200)
    await expect(api.json()).resolves.toMatchObject({
      locale: 'ru-RU', sourceRevision: 2, blocks: [{ type: 'hero', data: { heading: russianHeading } }],
    })
  })

  await test.step('previews, approves, and publishes the exact submitted page revision', async () => {
    const title = 'Editorial review target'
    const slug = 'editorial-review-target'
    const publishedHeading = 'Public edition before editorial review'
    const submittedHeading = 'Submitted editorial revision'
    const laterHeading = 'Later draft outside the editorial review'
    const editorEmail = 'editorial-review-editor@morfira.test'
    const editorPassword = randomUUID()

    const [csrf, ownerIdentity] = await Promise.all([
      page.request.get('/api/v1/auth/csrf'),
      page.request.get('/api/v1/auth/me'),
    ])
    expect(csrf.status()).toBe(200)
    expect(ownerIdentity.status()).toBe(200)
    const { token } = await csrf.json() as components['schemas']['CsrfToken']
    const { id: ownerId } = await ownerIdentity.json() as components['schemas']['AuthenticatedUser']
    const headers = { 'X-CSRF-Token': token }
    const createEditor = await page.request.post('/api/v1/admin/users', {
      headers, data: { email: editorEmail, password: editorPassword, role: 'editor' },
    })
    expect(createEditor.status()).toBe(201)
    const { id: editorId } = await createEditor.json() as components['schemas']['UserSummary']
    const createDraft = await page.request.post('/api/v1/admin/pages', {
      headers, data: { title, slug, locale: 'en' },
    })
    expect(createDraft.status()).toBe(201)
    const draft = await createDraft.json() as components['schemas']['Page']
    const firstSave = await page.request.put(`/api/v1/admin/pages/${draft.id}`, {
      headers,
      data: {
        title, slug, version: draft.version, seo: draft.seo, layout: draft.layout, locale: draft.locale,
        translationGroupId: draft.translationGroupId,
        blocks: [{ id: randomUUID(), type: 'hero', data: { heading: publishedHeading } }],
      } satisfies components['schemas']['UpdatePageRequest'],
    })
    expect(firstSave.status()).toBe(200)
    const baseline = await firstSave.json() as components['schemas']['Page']
    const publish = await page.request.post(`/api/v1/admin/pages/${draft.id}/publish`, {
      headers, data: { version: baseline.version },
    })
    expect(publish.status()).toBe(200)
    const baselinePublication = await publish.json() as components['schemas']['PublishedPage']
    const submittedVersion = baseline.version + 1

    const editorContext = await browser.newContext()
    try {
      const editor = await editorContext.newPage()
      await editor.goto(`/admin/pages?draft=${draft.id}`)
      await editor.getByLabel('Email').fill(editorEmail)
      await editor.getByLabel('Password').fill(editorPassword)
      await editor.getByRole('button', { name: 'Sign in', exact: true }).click()
      await editor.getByRole('button', { name: 'Interface language' }).click()
      await expect(editor.getByRole('heading', { name: 'Изменение страницы', exact: true })).toBeVisible()

      const heading = editor.getByLabel('Заголовок блока')
      const save = editor.getByRole('button', { name: 'Сохранить ревизию', exact: true })
      const submit = editor.getByRole('button', { name: 'Отправить на проверку', exact: true })
      await expect(heading).toHaveValue(publishedHeading)
      await heading.fill(submittedHeading)
      await expect(submit).toBeDisabled()
      await save.click()
      await expect(editor.getByText(`Ревизия черновика ${submittedVersion}`, { exact: true })).toBeVisible()
      const [submission] = await Promise.all([
        editor.waitForResponse((response) => response.url().endsWith(`/api/v1/admin/pages/${draft.id}/reviews`)
          && response.request().method() === 'POST'),
        submit.click(),
      ])
      expect(submission.status()).toBe(201)
      expect(submission.request().postDataJSON()).toEqual({ revision: submittedVersion })
      const review = await submission.json() as components['schemas']['PageReview']
      expect(review).toMatchObject({ revision: submittedVersion, status: 'pending', submittedBy: editorId })
      const reviewPublishPath = `/api/v1/admin/page-reviews/${review.id}/publish`
      const pendingPublication = await page.request.post(reviewPublishPath, { headers })
      expect(pendingPublication.status()).toBe(409)
      await editor.getByRole('dialog').getByRole('button', { name: 'Закрыть', exact: true }).click()
      await heading.fill(laterHeading)
      await save.click()
      await expect(editor.getByText(`Ревизия черновика ${submittedVersion + 1}`, { exact: true })).toBeVisible()

      const reviewPreviewPath = `/_preview/page-reviews/${review.id}`
      await editor.getByRole('button', { name: 'История согласований', exact: true }).click()
      const editorHistory = editor.getByRole('dialog', { name: 'История согласований', exact: true })
      await expect(editorHistory.getByRole('link', { name: 'Предпросмотр отправленной ревизии', exact: true }))
        .toHaveAttribute('href', reviewPreviewPath)
      const [editorPreview, anonymousPreview, missingPreview, latestPreview] = await Promise.all([
        editor.request.get(reviewPreviewPath),
        request.get(reviewPreviewPath),
        editor.request.get(`/_preview/page-reviews/${randomUUID()}`),
        editor.request.get(`/_preview/pages/${draft.id}`),
      ])
      expect(editorPreview.status()).toBe(200)
      expect(await editorPreview.text()).toContain(submittedHeading)
      expect(anonymousPreview.status()).toBe(401)
      expect(await anonymousPreview.text()).not.toContain(submittedHeading)
      expect(missingPreview.status()).toBe(404)
      expect(latestPreview.status()).toBe(200)
      expect(await latestPreview.text()).toContain(laterHeading)
      for (const response of [editorPreview, missingPreview]) {
        expect(response.headers()['cache-control']).toContain('private')
        expect(response.headers()['cache-control']).toContain('no-store')
        expect(response.headers()['x-robots-tag']).toContain('noindex')
        expect(response.headers()['x-robots-tag']).toContain('nofollow')
      }

      const editorCsrf = await editor.request.get('/api/v1/auth/csrf')
      expect(editorCsrf.status()).toBe(200)
      const { token: editorToken } = await editorCsrf.json() as components['schemas']['CsrfToken']
      const denied = await editor.request.patch(`/api/v1/admin/page-reviews/${review.id}`, {
        headers: { 'X-CSRF-Token': editorToken },
        data: { status: 'approved' },
      })
      expect(denied.status()).toBe(403)
      const deniedThemeInstall = await editor.request.post(themeInstallPath, {
        headers: { 'X-CSRF-Token': editorToken }, data: themeManifest,
      })
      expect(deniedThemeInstall.status()).toBe(403)
      await editor.goto('/admin/settings')
      await expect(editor.getByRole('heading', { name: 'Настройки', exact: true })).toBeVisible()
      await expect(editor.getByRole('heading', { name: 'Установка темы', exact: true })).toHaveCount(0)

      await page.goto('/admin/pages')
      await page.getByRole('button', { name: 'Очередь согласований', exact: true }).click()
      const queue = page.getByRole('dialog', { name: 'Очередь согласований', exact: true })
      const reviewRow = queue.getByRole('row').filter({ hasText: title })
      const publishReview = reviewRow.getByRole('button', { name: 'Опубликовать одобренную ревизию', exact: true })
      await expect(reviewRow.getByRole('cell', { name: String(submittedVersion), exact: true })).toBeVisible()
      await expect(reviewRow.getByRole('cell', { name: 'На проверке', exact: true })).toBeVisible()
      await expect(publishReview).toHaveCount(0)
      const previewLink = reviewRow.getByRole('link', { name: 'Предпросмотр отправленной ревизии', exact: true })
      await expect(previewLink).toHaveAttribute('href', reviewPreviewPath)
      const [previewTab] = await Promise.all([
        page.context().waitForEvent('page'),
        previewLink.click(),
      ])
      try {
        await expect(previewTab).toHaveURL(new RegExp(`${reviewPreviewPath}$`))
        await expect(previewTab.getByText(`Review preview · revision ${submittedVersion}`, { exact: true })).toBeVisible()
        await expect(previewTab.getByRole('heading', { name: submittedHeading, exact: true })).toBeVisible()
        await expect(previewTab.getByText(laterHeading, { exact: true })).toHaveCount(0)
        await expect(previewTab.getByText(publishedHeading, { exact: true })).toHaveCount(0)
      } finally {
        await previewTab.close()
      }
      const [decision] = await Promise.all([
        page.waitForResponse((response) => response.url().endsWith(`/api/v1/admin/page-reviews/${review.id}`)
          && response.request().method() === 'PATCH'),
        reviewRow.getByRole('button', { name: 'Одобрить', exact: true }).click(),
      ])
      expect(decision.status()).toBe(200)
      await expect(decision.json()).resolves.toMatchObject({
        id: review.id, revision: submittedVersion, status: 'approved', decidedBy: ownerId,
      })
      await queue.getByRole('combobox', { name: 'Статус согласования', exact: true }).click()
      await page.getByRole('option', { name: 'Все статусы', exact: true }).click()
      await expect(reviewRow.getByRole('cell', { name: String(submittedVersion), exact: true })).toBeVisible()
      await expect(reviewRow.getByRole('cell', { name: 'Одобрено', exact: true })).toBeVisible()
      await expect(previewLink).toHaveAttribute('href', reviewPreviewPath)

      const [latest, liveHtml, liveApi] = await Promise.all([
        page.request.get(`/api/v1/admin/pages/${draft.id}`),
        request.get(`/${slug}`),
        request.get(`/api/v1/content/pages/${slug}`),
      ])
      expect(latest.status()).toBe(200)
      await expect(latest.json()).resolves.toMatchObject({
        version: submittedVersion + 1,
        blocks: [{ type: 'hero', data: { heading: laterHeading } }],
      })
      expect(liveHtml.status()).toBe(200)
      const body = await liveHtml.text()
      expect(body).toContain(publishedHeading)
      expect(body).not.toContain(submittedHeading)
      expect(body).not.toContain(laterHeading)
      expect(liveApi.status()).toBe(200)
      await expect(liveApi.json()).resolves.toMatchObject({
        sourceRevision: baseline.version,
        blocks: [{ type: 'hero', data: { heading: publishedHeading } }],
      })

      const forbiddenPublication = await editor.request.post(reviewPublishPath, {
        headers: { 'X-CSRF-Token': editorToken },
      })
      expect(forbiddenPublication.status()).toBe(403)
      const missingCsrf = await page.request.post(reviewPublishPath)
      expect(missingCsrf.status()).toBe(403)

      await publishReview.click()
      const confirmation = queue.getByRole('group', { name: 'Подтверждение публикации' })
      const [reviewPublication] = await Promise.all([
        page.waitForResponse((response) => response.url().endsWith(reviewPublishPath)
          && response.request().method() === 'POST'),
        confirmation.getByRole('button', { name: 'Подтвердить публикацию', exact: true }).click(),
      ])
      expect(reviewPublication.status()).toBe(200)
      const publication = await reviewPublication.json() as components['schemas']['PublishedPage']
      expect(publication).toMatchObject({
        pageId: draft.id,
        sourceRevision: submittedVersion,
        url: `/${slug}`,
        blocks: [{ type: 'hero', data: { heading: submittedHeading } }],
      })
      await expect(queue.getByRole('alert').filter({ hasText: `Одобренная ревизия ${submittedVersion} опубликована.` }))
        .toBeVisible()
      await expect(queue.getByRole('link', { name: 'Открыть опубликованную страницу', exact: true }))
        .toHaveAttribute('href', new RegExp(`${publication.url}$`))

      const [currentDraft, reviewedHtml, reviewedApi] = await Promise.all([
        page.request.get(`/api/v1/admin/pages/${draft.id}`),
        request.get(`/${slug}`),
        request.get(`/api/v1/content/pages/${slug}`),
      ])
      expect(currentDraft.status()).toBe(200)
      await expect(currentDraft.json()).resolves.toMatchObject({
        version: submittedVersion + 1,
        blocks: [{ type: 'hero', data: { heading: laterHeading } }],
      })
      expect(reviewedHtml.status()).toBe(200)
      const reviewedBody = await reviewedHtml.text()
      expect(reviewedBody).toContain(submittedHeading)
      expect(reviewedBody).not.toContain(publishedHeading)
      expect(reviewedBody).not.toContain(laterHeading)
      expect(reviewedApi.status()).toBe(200)
      await expect(reviewedApi.json()).resolves.toMatchObject({
        snapshotId: publication.snapshotId,
        sourceRevision: submittedVersion,
        blocks: [{ type: 'hero', data: { heading: submittedHeading } }],
      })

      const replay = await page.request.post(reviewPublishPath, { headers })
      expect(replay.status()).toBe(200)
      await expect(replay.json()).resolves.toEqual(publication)

      const latestPublication = await page.request.post(`/api/v1/admin/pages/${draft.id}/publish`, {
        headers, data: { version: submittedVersion + 1 },
      })
      expect(latestPublication.status()).toBe(200)
      const stalePublication = await page.request.post(reviewPublishPath, { headers })
      expect(stalePublication.status()).toBe(409)
      const protectedApi = await request.get(`/api/v1/content/pages/${slug}`)
      expect(protectedApi.status()).toBe(200)
      const activePublication = await protectedApi.json() as components['schemas']['PublishedPage']
      expect(activePublication).toMatchObject({
        sourceRevision: submittedVersion + 1,
        blocks: [{ type: 'hero', data: { heading: laterHeading } }],
      })

      await test.step('shows publication snapshots and preserves them after unpublishing', async () => {
        const historyPath = `/api/v1/admin/pages/${draft.id}/publication-history`
        const historyReads: URL[] = []
        const trackHistoryRead = (started: BrowserRequest) => {
          const url = new URL(started.url())
          if (started.method() === 'GET' && url.pathname === historyPath) historyReads.push(url)
        }
        const snapshots = [activePublication, publication, baselinePublication].map(({ snapshotId, sourceRevision, title, locale, url }) => ({
          snapshotId, sourceRevision, title, locale, url, publishedAt: expect.any(String),
        }))
        page.on('request', trackHistoryRead)
        try {
          await page.goto(`/admin/pages?draft=${draft.id}`)
          const openHistory = page.getByRole('button', { name: 'История публикаций', exact: true })
          await expect(openHistory).toBeVisible()
          await page.waitForLoadState('networkidle')
          expect(historyReads).toHaveLength(0)

          const history = page.getByRole('dialog', { name: 'История публикаций', exact: true })
          const openAndReadHistory = async () => {
            const [response] = await Promise.all([
              page.waitForResponse((result) => result.request().method() === 'GET' && new URL(result.url()).pathname === historyPath),
              openHistory.click(),
            ])
            expect(response.status()).toBe(200)
            return response
          }
          const firstHistory = await openAndReadHistory()
          await expect(firstHistory.json()).resolves.toMatchObject({
            items: snapshots.map((snapshot, index) => ({ ...snapshot, active: index === 0 })),
            hasMore: false,
          })
          const currentRow = history.getByRole('row').filter({
            has: page.getByRole('cell', { name: String(activePublication.sourceRevision), exact: true }),
          })
          await expect(currentRow.getByText('Действующая публикация', { exact: true })).toBeVisible()
          for (const earlier of [publication, baselinePublication]) {
            const earlierRow = history.getByRole('row').filter({
              has: page.getByRole('cell', { name: String(earlier.sourceRevision), exact: true }),
            })
            await expect(earlierRow.getByText('Архивный снимок', { exact: true })).toBeVisible()
          }
          await page.waitForLoadState('networkidle')
          expect(historyReads).toHaveLength(1)

          const publicLink = history.getByRole('link', { name: 'Открыть опубликованную страницу', exact: true })
          await expect(publicLink).toHaveCount(1)
          await expect(publicLink).toHaveAttribute('href', new RegExp(`${activePublication.url}$`))
          const [publishedTab] = await Promise.all([page.context().waitForEvent('page'), publicLink.click()])
          try {
            await expect(publishedTab.getByRole('heading', { name: laterHeading, exact: true })).toBeVisible()
          } finally {
            await publishedTab.close()
          }

          await history.getByRole('button', { name: 'Закрыть', exact: true }).click()
          const unpublish = await page.request.delete(`/api/v1/admin/pages/${draft.id}/publish`, { headers })
          expect(unpublish.status()).toBe(204)
          const reread = await openAndReadHistory()
          await expect(reread.json()).resolves.toMatchObject({
            items: snapshots.map((snapshot) => ({ ...snapshot, active: false })),
            hasMore: false,
          })
          await expect(history.getByText('Архивный снимок', { exact: true })).toHaveCount(3)
          await expect(publicLink).toHaveCount(0)
          await page.waitForLoadState('networkidle')
          expect(historyReads).toHaveLength(2)
          const [unpublishedHtml, unpublishedApi] = await Promise.all([
            request.get(`/${slug}`),
            request.get(`/api/v1/content/pages/${slug}`),
          ])
          expect(unpublishedHtml.status()).toBe(404)
          expect(unpublishedApi.status()).toBe(404)
        } finally {
          page.off('request', trackHistoryRead)
        }
      })
    } finally {
      await editorContext.close()
    }
  })

  await test.step('shows the optional extension catalog without affecting installed extensions', async () => {
    await page.goto('/admin/extensions')
    await expect(page.getByText('Morfira publication observer', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Открыть каталог расширений', exact: true }).click()
    const catalog = page.getByRole('dialog', { name: 'Каталог расширений', exact: true })
    await expect(catalog.getByText('Для этого сайта не настроен удалённый каталог расширений.', { exact: true })).toBeVisible()
    await catalog.getByRole('button', { name: 'Закрыть', exact: true }).click()
  })

  await test.step('installs a declarative theme from Settings and publishes with its palette', async () => {
    expect((await page.request.post(themeInstallPath, { data: themeManifest })).status()).toBe(403)
    await page.goto('/admin/settings')
    await expect(page.getByRole('heading', { name: 'Установка темы', exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Открыть каталог тем', exact: true }).click()
    const remoteCatalog = page.getByRole('dialog', { name: 'Каталог тем', exact: true })
    await expect(remoteCatalog.getByText('Для этого сайта не настроен удалённый каталог тем.', { exact: true })).toBeVisible()
    await remoteCatalog.getByRole('button', { name: 'Закрыть', exact: true }).click()
    const install = page.getByRole('button', { name: 'Установить тему', exact: true })
    await expect(install).toBeDisabled()
    await page.getByLabel('JSON-файл темы', { exact: true }).setInputFiles({
      name: 'harbor-night.json',
      mimeType: 'application/json',
      buffer: Buffer.from(JSON.stringify(themeManifest)),
    })
    await expect(page.getByText(`${themeManifest.name} · ${themeManifest.id} · ${themeManifest.version}`, { exact: true })).toBeVisible()
    const [installed] = await Promise.all([
      page.waitForResponse((response) => response.url().endsWith(themeInstallPath) && response.request().method() === 'POST'),
      install.click(),
    ])
    expect(installed.status()).toBe(201)
    expect(installed.request().postDataJSON()).toEqual(themeManifest)
    await expect(page.getByText(`Тему «${themeManifest.name}» можно выбрать в разделе «Страницы».`, { exact: true })).toBeVisible()

    const csrf = await page.request.get('/api/v1/auth/csrf')
    expect(csrf.status()).toBe(200)
    const { token } = await csrf.json() as components['schemas']['CsrfToken']
    const headers = { 'X-CSRF-Token': token }
    const replay = await page.request.post(themeInstallPath, { headers, data: themeManifest })
    expect(replay.status()).toBe(200)
    await expect(replay.json()).resolves.toEqual(await installed.json())

    const slug = 'installed-theme-fixture'
    const heading = 'Published with Harbor Night'
    const create = await page.request.post('/api/v1/admin/pages', {
      headers,
      data: { title: 'Installed theme fixture', slug, locale: 'en' },
    })
    expect(create.status()).toBe(201)
    const draft = await create.json() as components['schemas']['Page']
    const draftPath = `/api/v1/admin/pages/${draft.id}`
    await page.goto(`/admin/pages?draft=${draft.id}`)
    await page.getByRole('combobox', { name: 'Тема', exact: true }).click()
    await page.getByRole('option', { name: themeManifest.name, exact: true }).click()
    await page.getByRole('button', { name: 'Добавить Hero', exact: true }).click()
    await page.getByRole('textbox', { name: 'Заголовок блока', exact: true }).fill(heading)
    const [save] = await Promise.all([
      page.waitForResponse((response) => response.url().endsWith(draftPath) && response.request().method() === 'PUT'),
      page.getByRole('button', { name: 'Сохранить ревизию', exact: true }).click(),
    ])
    expect(save.status()).toBe(200)
    const layout = { theme: themeManifest.id, template: 'standard' }
    await expect(save.json()).resolves.toMatchObject({ layout, version: draft.version + 1 })
    await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
    await expect(page.getByText(new RegExp(`Ревизия ${draft.version + 1} опубликована`))).toBeVisible()

    const [themedHtml, themedApi] = await Promise.all([
      request.get(`/${slug}`),
      request.get(`/api/v1/content/pages/${slug}`),
    ])
    expect(themedHtml.status()).toBe(200)
    expect(await themedHtml.text()).toMatch(new RegExp(`--morfira-theme-background:\\s*${themeManifest.palette.background}`, 'i'))
    expect(themedApi.status()).toBe(200)
    await expect(themedApi.json()).resolves.toMatchObject({ layout, sourceRevision: draft.version + 1 })
    await page.goto(`/${slug}`)
    await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible()
    await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(19, 39, 59)')
  })

  await test.step('requires approval of the exact revision under the site publication policy', async () => {
    await page.goto('/admin/settings')
    const setting = page.getByRole('switch', { name: 'Требовать согласование перед публикацией страниц' })
    const saveSettings = page.getByRole('button', { name: 'Сохранить настройки', exact: true })
    await expect(setting).toBeEnabled()
    await expect(setting).not.toBeChecked()
    await setting.check()
    await saveSettings.click()
    await expect(page.getByText('Настройки сайта сохранены.', { exact: true })).toBeVisible()
    await page.reload()
    await expect(setting).toBeChecked()

    const csrf = await page.request.get('/api/v1/auth/csrf')
    expect(csrf.status()).toBe(200)
    const { token } = await csrf.json() as components['schemas']['CsrfToken']
    const headers = { 'X-CSRF-Token': token }
    const create = await page.request.post('/api/v1/admin/pages', {
      headers, data: { title: 'Approval policy fixture', slug: 'approval-policy-fixture', locale: 'en' },
    })
    expect(create.status()).toBe(201)
    const draft = await create.json() as components['schemas']['Page']
    const draftPath = `/api/v1/admin/pages/${draft.id}`
    const scheduleData = { sourceVersion: draft.version, scheduledAt: new Date(Date.now() + 600_000).toISOString() }
    try {
      await page.goto(`/admin/pages?draft=${draft.id}`)
      await expect(page.getByText('Для публикации страниц требуется согласование.', { exact: false })).toBeVisible()
      const [publishDenied] = await Promise.all([
        page.waitForResponse((response) => response.url().endsWith(`${draftPath}/publish`)),
        page.getByRole('button', { name: 'Опубликовать', exact: true }).click(),
      ])
      expect(publishDenied.status()).toBe(409)
      await expect(publishDenied.json()).resolves.toMatchObject({ code: 'page_approval_required' })
      await expect(page.getByText('Согласуйте эту ревизию перед публикацией или планированием.', { exact: true })).toBeVisible()
      const submit = await page.request.post(`${draftPath}/reviews`, { headers, data: { revision: draft.version } })
      expect(submit.status()).toBe(201)
      const review = await submit.json() as components['schemas']['PageReview']
      const scheduleDenied = await page.request.put(`${draftPath}/schedule`, { headers, data: scheduleData })
      expect(scheduleDenied.status()).toBe(409)
      await expect(scheduleDenied.json()).resolves.toMatchObject({ code: 'page_approval_required' })
      expect((await request.get('/api/v1/content/pages/approval-policy-fixture')).status()).toBe(404)

      const approved = await page.request.patch(`/api/v1/admin/page-reviews/${review.id}`, {
        headers, data: { status: 'approved' },
      })
      expect(approved.status()).toBe(200)
      const schedule = await page.request.put(`${draftPath}/schedule`, { headers, data: scheduleData })
      expect(schedule.status()).toBe(200)
      await expect(schedule.json()).resolves.toMatchObject({ sourceVersion: draft.version, status: 'pending' })
      const publication = await page.request.post(`${draftPath}/publish`, { headers, data: { version: draft.version } })
      expect(publication.status()).toBe(200)
      const published = await request.get('/api/v1/content/pages/approval-policy-fixture')
      expect(published.status()).toBe(200)
      await expect(published.json()).resolves.toMatchObject({ sourceRevision: draft.version })
    } finally {
      await page.goto('/admin/settings')
      if (await setting.isChecked()) {
        await setting.uncheck()
        await saveSettings.click()
        await expect(page.getByText('Настройки сайта сохранены.', { exact: true })).toBeVisible()
      }
    }
  })

  await test.step('schedules an approved earlier revision from the review queue', async () => {
    const title = 'Reviewed scheduler fixture'
    const newerTitle = 'Newer draft beyond the scheduled revision'
    const slug = 'reviewed-scheduler-fixture'
    const csrf = await page.request.get('/api/v1/auth/csrf')
    expect(csrf.status()).toBe(200)
    const { token } = await csrf.json() as components['schemas']['CsrfToken']
    const headers = { 'X-CSRF-Token': token }
    const create = await page.request.post('/api/v1/admin/pages', { headers, data: { title, slug, locale: 'en' } })
    expect(create.status()).toBe(201)
    const draft = await create.json() as components['schemas']['Page']
    const draftPath = `/api/v1/admin/pages/${draft.id}`
    const submission = await page.request.post(`${draftPath}/reviews`, { headers, data: { revision: draft.version } })
    expect(submission.status()).toBe(201)
    const review = await submission.json() as components['schemas']['PageReview']
    const reviewPath = `/api/v1/admin/page-reviews/${review.id}`
    const date = { scheduledAt: new Date(Date.now() + 600_000).toISOString() }
    expect((await page.request.put(`${reviewPath}/schedule`, { headers, data: date })).status()).toBe(409)
    expect((await page.request.patch(reviewPath, { headers, data: { status: 'approved' } })).status()).toBe(200)
    expect((await page.request.put(`${reviewPath}/schedule`, { data: date })).status()).toBe(403)

    const later = await page.request.put(draftPath, {
      headers,
      data: {
        title: newerTitle, slug: 'newer-scheduler-draft', version: draft.version,
        seo: draft.seo, layout: draft.layout, locale: draft.locale, translationGroupId: draft.translationGroupId,
        blocks: [],
      } satisfies components['schemas']['UpdatePageRequest'],
    })
    expect(later.status()).toBe(200)
    await expect(later.json()).resolves.toMatchObject({ version: draft.version + 1 })

    const firstSchedule = await page.request.put(`${reviewPath}/schedule`, { headers, data: date })
    expect(firstSchedule.status()).toBe(200)
    expect((await page.request.delete(`${draftPath}/schedule`, { headers })).status()).toBe(200)
    const cancelled = await page.request.get(`${draftPath}/schedule`)
    await expect(cancelled.json()).resolves.toMatchObject({ status: 'cancelled', pageReviewId: review.id })

    await page.goto('/admin/pages')
    await page.getByRole('button', { name: 'Очередь согласований', exact: true }).click()
    const queue = page.getByRole('dialog', { name: 'Очередь согласований', exact: true })
    await queue.getByRole('combobox', { name: 'Статус согласования' }).click()
    await page.getByRole('option', { name: 'Одобрено', exact: true }).click()
    const row = queue.getByRole('row').filter({ hasText: title })
    await row.getByRole('button', { name: 'Запланировать одобренную ревизию', exact: true }).click()
    const confirmation = queue.getByRole('group', { name: 'Запланировать публикацию одобренной ревизии' })
    const releaseTime = await page.evaluate(() => {
      const date = new Date(Date.now() + 75_000)
      return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16)
    })
    await confirmation.getByLabel('Опубликовать в', { exact: true }).fill(releaseTime)
    const [scheduled] = await Promise.all([
      page.waitForResponse((response) => response.url().endsWith(`${reviewPath}/schedule`) && response.request().method() === 'PUT'),
      confirmation.getByRole('button', { name: 'Подтвердить расписание', exact: true }).click(),
    ])
    expect(scheduled.status()).toBe(200)
    const schedule = await scheduled.json() as components['schemas']['PublicationSchedule']
    expect(schedule).toMatchObject({ targetId: draft.id, sourceVersion: draft.version, pageReviewId: review.id, status: 'pending' })
    await expect(queue.getByRole('alert').filter({ hasText: `Публикация одобренной ревизии ${draft.version} запланирована` })).toBeVisible()
    const scheduleFromPage = await page.request.get(`${draftPath}/schedule`)
    await expect(scheduleFromPage.json()).resolves.toEqual(schedule)
    expect((await request.get(`/api/v1/content/pages/${slug}`)).status()).toBe(404)

    await test.step('loads the page publication schedule overview on demand and filters by status', async () => {
      const cancelledPage = await page.request.post('/api/v1/admin/pages', {
        headers,
        data: { title: 'Cancelled publication fixture', slug: 'cancelled-publication-fixture', locale: 'en' },
      })
      expect(cancelledPage.status()).toBe(201)
      const cancelledDraft = await cancelledPage.json() as components['schemas']['Page']
      const cancelledSchedulePath = `/api/v1/admin/pages/${cancelledDraft.id}/schedule`
      expect((await page.request.put(cancelledSchedulePath, { headers, data: { sourceVersion: cancelledDraft.version, ...date } })).status()).toBe(200)
      expect((await page.request.delete(cancelledSchedulePath, { headers })).status()).toBe(200)

      const overviewPath = '/api/v1/admin/page-publication-schedules'
      const overviewReads: URL[] = []
      const trackOverviewRead = (started: BrowserRequest) => {
        const url = new URL(started.url())
        if (started.method() === 'GET' && url.pathname === overviewPath) overviewReads.push(url)
      }
      page.on('request', trackOverviewRead)
      try {
        await page.goto('/admin/pages')
        const openOverview = page.getByRole('button', { name: 'Расписание публикаций', exact: true })
        await expect(openOverview).toBeVisible()
        await page.waitForLoadState('networkidle')
        expect(overviewReads).toHaveLength(0)

        await openOverview.click()
        const overview = page.getByRole('dialog', { name: 'Расписание публикаций', exact: true })
        const draftUrl = `/admin/pages?draft=${draft.id}`
        const cancelledUrl = `/admin/pages?draft=${cancelledDraft.id}`
        const reviewedRow = overview.getByRole('row').filter({ has: page.locator(`a[href="${draftUrl}"]`) })
        const cancelledRow = overview.getByRole('row').filter({ has: page.locator(`a[href="${cancelledUrl}"]`) })
        await expect(reviewedRow.getByRole('cell', { name: String(draft.version), exact: true })).toBeVisible()
        await expect(reviewedRow.getByRole('link', { name: 'Предпросмотр отправленной ревизии', exact: true }))
          .toHaveAttribute('href', `/_preview/page-reviews/${review.id}`)
        await expect(cancelledRow).toHaveCount(0)
        await page.waitForLoadState('networkidle')
        expect(overviewReads).toHaveLength(1)
        expect(Object.fromEntries(overviewReads[0].searchParams)).toEqual({ status: 'pending', limit: '25', offset: '0' })

        const [openedDraft] = await Promise.all([
          page.context().waitForEvent('page'),
          reviewedRow.getByRole('link', { name: 'Открыть черновик в новой вкладке', exact: true }).click(),
        ])
        try {
          await expect(openedDraft).toHaveURL(new URL(draftUrl, page.url()).href)
          await expect(openedDraft.getByRole('textbox', { name: 'Заголовок', exact: true }).last()).toHaveValue(newerTitle)
          await expect(openedDraft.getByText('Чтобы изменить время публикации, откройте одобренную заявку на согласование.', { exact: true })).toBeVisible()
        } finally {
          await openedDraft.close()
        }

        await overview.getByRole('combobox', { name: 'Статус расписания', exact: true }).click()
        await page.getByRole('option', { name: 'отменено', exact: true }).click()
        await expect(cancelledRow).toBeVisible()
        await expect(reviewedRow).toHaveCount(0)
        await page.waitForLoadState('networkidle')
        expect(overviewReads).toHaveLength(2)
        expect(Object.fromEntries(overviewReads[1].searchParams)).toEqual({ status: 'cancelled', limit: '25', offset: '0' })
      } finally {
        page.off('request', trackOverviewRead)
      }
    })
  })

  await page.goto('/admin/content-types')
  await expect(page.getByRole('heading', { name: 'Типы контента' })).toBeVisible()
  await page.getByLabel('Название').first().fill('Articles')
  await page.getByLabel('API-имя').first().fill('articles')
  await page.getByRole('button', { name: 'Создать тип' }).click()
  await expect(page.getByText('Тип контента «Articles» создан.')).toBeVisible()
  await page.getByRole('button', { name: 'Добавить поле' }).click()
  await page.getByLabel('Подпись').fill('Body')
  await page.getByLabel('Ключ').fill('body')
  await page.getByLabel('Тип').click()
  await page.getByRole('option', { name: 'richText' }).click()
  await page.getByRole('button', { name: 'Добавить поле' }).click()
  await page.getByLabel('Подпись').last().fill('Cover image')
  await page.getByLabel('Ключ').last().fill('coverImage')
  await page.getByLabel('Тип').last().click()
  await page.getByRole('option', { name: 'media' }).click()
  await page.getByRole('button', { name: 'Сохранить схему' }).click()
  await expect(page.getByText('Версия схемы 2 сохранена.')).toBeVisible()

  await page.goto('/admin/entries')
  await expect(page.getByRole('heading', { name: 'Материалы' })).toBeVisible()
  await page.getByLabel('Тип контента').click()
  await page.getByRole('option', { name: 'Articles (articles)' }).click()
  await page.getByRole('button', { name: 'Новый' }).click()
  await page.getByRole('textbox', { name: 'Заголовок', exact: true }).fill('Rich article')
  await page.getByLabel('Slug').fill('rich-article')
  const richText = page.getByRole('textbox', { name: 'Body' })
  await expect(richText).toHaveClass(/\bmw-content\b/)
  await richText.fill('Safe formatted content')
  await richText.press('ControlOrMeta+a')
  await richText.press('ControlOrMeta+b')
  await expect(richText.locator('strong')).toHaveText('Safe formatted content')
  await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
  await expect(page.getByText('Черновик версии 1 сохранён.')).toBeVisible()
  await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
  await expect(page.getByText('Версия 1 опубликована.')).toBeVisible()

  const publishedEntryApi = await request.get('/api/v1/content/entries/articles/rich-article')
  expect(publishedEntryApi.status()).toBe(200)
  const publishedEntry = await publishedEntryApi.json()
  expect(publishedEntry.values.body).toContain('<strong>Safe formatted content</strong>')

  const publishedEntryPage = await request.get('/content/articles/rich-article')
  expect(publishedEntryPage.status()).toBe(200)
  expect(await publishedEntryPage.text()).toContain('<strong>Safe formatted content</strong>')

  await page.goto('/admin/content-types')
  await page.getByLabel('Название').first().fill('Authors')
  await page.getByLabel('API-имя').first().fill('authors')
  await page.getByRole('button', { name: 'Создать тип' }).click()
  await expect(page.getByText('Тип контента «Authors» создан.')).toBeVisible()

  await page.goto('/admin/entries')
  await page.getByLabel('Тип контента').click()
  await page.getByRole('option', { name: 'Authors (authors)' }).click()
  await page.getByRole('button', { name: 'Новый' }).click()
  await page.getByRole('textbox', { name: 'Заголовок', exact: true }).fill('Author One')
  await page.getByLabel('Slug').fill('author-one')
  await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
  await expect(page.getByRole('button', { name: /Author One/ })).toBeVisible()
  await page.getByRole('button', { name: 'Новый' }).click()
  await page.getByRole('textbox', { name: 'Заголовок', exact: true }).fill('Author Two')
  await page.getByLabel('Slug').fill('author-two')
  await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
  await expect(page.getByRole('button', { name: /Author Two/ })).toBeVisible()

  await page.goto('/admin/content-types')
  await page.getByRole('button', { name: /Articles/ }).click()
  await page.getByRole('button', { name: 'Добавить поле' }).click()
  await page.getByLabel('Подпись').last().fill('Related authors')
  await page.getByLabel('Ключ').last().fill('relatedAuthors')
  await page.getByLabel('Тип').last().click()
  await page.getByRole('option', { name: 'relation' }).click()
  await page.getByLabel('Целевой тип').click()
  await page.getByRole('option', { name: 'Authors' }).click()
  await page.getByLabel('Разрешить несколько').click()
  await page.getByRole('button', { name: 'Сохранить схему' }).click()
  await expect(page.getByText('Версия схемы 3 сохранена.')).toBeVisible()

  await page.goto('/admin/entries')
  await page.getByLabel('Тип контента').click()
  await page.getByRole('option', { name: 'Articles (articles)' }).click()
  await page.getByRole('button', { name: /Rich article/ }).click()
  await expect(richText.locator('strong')).toHaveText('Safe formatted content')
  await page.getByLabel('Related authors').click()
  await page.getByRole('option', { name: 'Author Two' }).click()
  await page.getByRole('option', { name: 'Author One' }).click()
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
  await expect(page.getByText('Черновик версии 2 сохранён.')).toBeVisible()
  await page.getByRole('button', { name: 'Опубликовать', exact: true }).click()
  await expect(page.getByText('Версия 2 опубликована.')).toBeVisible()

  const relatedEntryApi = await request.get('/api/v1/content/entries/articles/rich-article')
  const relatedEntry = await relatedEntryApi.json()
  expect(relatedEntry.values.relatedAuthors).toHaveLength(2)
  expect(relatedEntry.values.relatedAuthors[0]).not.toBe(relatedEntry.values.relatedAuthors[1])
  expect(await (await request.get('/content/articles/rich-article')).text()).toContain('<ol>')

  await page.goto('/admin/entries')
  await page.getByLabel('Тип контента').click()
  await page.getByRole('option', { name: 'Authors (authors)' }).click()
  await page.getByRole('button', { name: /Author One/ }).click()
  await expect(page.getByRole('heading', { name: 'Используется в материалах' })).toBeVisible()
  await page.getByRole('button', { name: /Rich article/ }).click()
  await expect(page.getByRole('textbox', { name: 'Заголовок', exact: true })).toHaveValue('Rich article')

  await page.getByRole('textbox', { name: 'Заголовок', exact: true }).fill('Changed article')
  await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
  await expect(page.getByText('Черновик версии 3 сохранён.')).toBeVisible()
  page.once('dialog', (dialog) => dialog.accept())
  await page.getByText('Ревизия 2 · Rich article').locator('xpath=../..').getByRole('button', { name: 'Восстановить' }).click()
  await expect(page.getByText('Ревизия 2 восстановлена как ревизия 4.')).toBeVisible()
  await expect(page.getByRole('textbox', { name: 'Заголовок', exact: true })).toHaveValue('Rich article')
  await expect(richText.locator('strong')).toHaveText('Safe formatted content')
  await expect((await request.get('/api/v1/content/entries/articles/rich-article')).json()).resolves.toMatchObject({ sourceVersion: 2, title: 'Rich article' })

  const media = {
    mimeType: 'image/webp', size: 1024, width: 640, height: 480, defaultAlt: 'Test image',
    collection: null, tags: [], variants: [], createdAt: '2026-11-20T00:00:00+00:00',
  }
  await page.route('**/api/v1/admin/media', (route) => route.fulfill({ json: { items: [
    { ...media, id: '0199b348-1d8f-7e2f-8672-9b8356792e43', originalName: 'private.webp', isPrivate: true },
    { ...media, id: '0199b348-1d8f-7e2f-8672-9b8356792e42', originalName: 'public.webp' },
  ] } }))
  await page.goto('/admin/media')
  const publicFile = page.getByText('public.webp', { exact: true })
  const privateFile = page.getByText('private.webp', { exact: true })
  const visibility = page.getByRole('combobox', { name: 'Видимость', exact: true })
  await expect(publicFile).toBeVisible()
  await expect(privateFile).toBeVisible()
  await expect(page.getByText('Закрытое изображение', { exact: true })).toBeVisible()
  await visibility.click()
  await page.getByRole('option', { name: 'Закрытые', exact: true }).click()
  await expect(publicFile).toHaveCount(0)
  await expect(privateFile).toBeVisible()
  await visibility.click()
  await page.getByRole('option', { name: 'Публичные', exact: true }).click()
  await expect(publicFile).toBeVisible()
  await expect(privateFile).toHaveCount(0)

  await page.goto('/admin/pages')
  await page.getByRole('row', { name: /Beta home/ }).getByRole('button', { name: 'Изменить' }).click()
  const privateImageWarning = 'Замените или уберите закрытые изображения перед публикацией.'
  const socialImage = page.getByRole('combobox', { name: 'Изображение для соцсетей', exact: true })
  await socialImage.click()
  await page.getByRole('option', { name: 'private.webp (закрытое)', exact: true }).click()
  await expect(socialImage).toHaveAccessibleDescription(privateImageWarning)
  await socialImage.click()
  await page.getByRole('option', { name: 'Без изображения', exact: true }).click()
  await expect(socialImage).not.toHaveAccessibleDescription(privateImageWarning)

  await page.getByRole('button', { name: 'Добавить изображение', exact: true }).click()
  const imageAsset = page.getByRole('combobox', { name: 'Медиафайл' })
  await expect(imageAsset).toHaveText('public.webp (640 × 480)')
  await imageAsset.click()
  await page.getByRole('option', { name: 'private.webp (закрытое) (640 × 480)', exact: true }).click()
  await expect(imageAsset).toHaveAccessibleDescription(privateImageWarning)
  await imageAsset.click()
  await page.getByRole('option', { name: 'public.webp (640 × 480)', exact: true }).click()
  await expect(imageAsset).not.toHaveAccessibleDescription(privateImageWarning)

  await page.goto('/admin/entries')
  await page.getByLabel('Тип контента').click()
  await page.getByRole('option', { name: 'Articles (articles)' }).click()
  await page.getByRole('button', { name: /Rich article/ }).click()
  const entryImage = page.getByRole('combobox', { name: 'Cover image', exact: true })
  await entryImage.click()
  await page.getByRole('option', { name: 'private.webp (закрытое)', exact: true }).click()
  await expect(entryImage).toHaveAccessibleDescription(privateImageWarning)
  await entryImage.click()
  await page.getByRole('option', { name: 'public.webp', exact: true }).click()
  await expect(entryImage).not.toHaveAccessibleDescription(privateImageWarning)

  await page.getByRole('link', { name: 'Импорт WordPress', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Импорт WordPress', exact: true })).toBeVisible()
  const sourceKey = page.getByRole('textbox', { name: 'Ключ источника', exact: true })
  await sourceKey.fill('studio-e2e')
  const wxrUpload = page.getByLabel('Файл WXR', { exact: true })
  const studioExport = {
    name: 'studio-export.xml',
    mimeType: 'application/xml',
    buffer: Buffer.from(`<rss xmlns:wp="http://wordpress.org/export/1.2/"
      xmlns:content="http://purl.org/rss/1.0/modules/content/">
      <channel><link>https://wordpress.example/</link><wp:wxr_version>1.2</wp:wxr_version>
      <wp:category><wp:category_nicename>studio-import</wp:category_nicename><wp:cat_name>Studio import</wp:cat_name></wp:category>
      <item><title>Studio import page</title><link>https://wordpress.example/legacy/studio-import-page/</link>
      <wp:post_id>99001</wp:post_id><wp:post_name>studio-import-page</wp:post_name>
      <wp:post_type>page</wp:post_type><wp:status>publish</wp:status>
      <wp:postmeta><wp:meta_key>_thumbnail_id</wp:meta_key><wp:meta_value>99002</wp:meta_value></wp:postmeta>
      <content:encoded><![CDATA[<h1 class="wp-block-heading" id="intro">Introduction</h1><p>Imported through Studio. <a href="https://wordpress.example/legacy/studio-second-page/">Read the second page</a></p>]]></content:encoded></item>
      <item><title>Studio attachment</title><wp:post_id>99002</wp:post_id>
      <wp:post_type>attachment</wp:post_type><wp:status>inherit</wp:status>
      <wp:attachment_url>https://wordpress.example/wp-content/uploads/studio.png</wp:attachment_url></item>
      <item><title>Studio second page</title><link>https://wordpress.example/legacy/studio-second-page/</link>
      <wp:post_id>99003</wp:post_id><wp:post_name>studio-second-page</wp:post_name>
      <wp:post_type>page</wp:post_type><wp:status>publish</wp:status>
      <content:encoded><![CDATA[<p>Imported in the second batch. <a href="https://wordpress.example/?page_id=99001#intro">Read the first page</a></p>]]></content:encoded></item>
      </channel></rss>`),
  }
  await wxrUpload.setInputFiles(studioExport)
  const previewImport = page.getByRole('button', { name: 'Предпросмотр импорта', exact: true })
  const applyImport = page.getByRole('button', { name: 'Создать черновики', exact: true })
  const importResponse = () => page.waitForResponse((response) =>
    response.url().endsWith('/api/v1/admin/imports/wordpress') && response.request().method() === 'POST',
  )
  const listDrafts = async () => {
    const response = await page.request.get('/api/v1/admin/pages')
    expect(response.ok()).toBeTruthy()
    return (await response.json() as components['schemas']['PageCollection']).items
  }
  const importedDrafts = async () => {
    return (await listDrafts())
      .map((item) => item.slug)
      .filter((slug) => ['studio-import-page', 'studio-second-page'].includes(slug))
      .sort()
  }
  const getDraft = async (slug: string) => {
    const draft = (await listDrafts()).find((item) => item.slug === slug)
    if (!draft) throw new Error(`Draft ${slug} is missing.`)

    const response = await page.request.get(`/api/v1/admin/pages/${draft.id}`)
    expect(response.ok()).toBeTruthy()
    return await response.json() as components['schemas']['Page']
  }

  const [dryRun] = await Promise.all([importResponse(), previewImport.click()])
  expect(dryRun.ok()).toBeTruthy()
  const dryRunReport = await dryRun.json()
  expect(dryRunReport).toMatchObject({ mode: 'dry-run', counts: { planned: 2 } })
  await expect(page.getByText('/studio-import-page', { exact: true })).toBeVisible()
  expect(await importedDrafts()).toHaveLength(0)

  const reportTable = page.getByRole('table', { name: 'Отчёт импорта WordPress' })
  const reportRow = reportTable.getByRole('row', { name: /Studio import page/ })
  const openDraftLabel = 'Открыть черновик в новой вкладке'
  await expect(reportRow.getByRole('link', { name: openDraftLabel })).toHaveCount(0)
  await expect(reportRow.getByText('Миниатюра отсутствует')).toBeVisible()
  await expect(reportRow.getByText('Редирект запланирован')).toBeVisible()
  const attachmentTable = page.getByRole('table', { name: 'Вложения', exact: true })
  await expect(attachmentTable.getByRole('row', { name: /99002/ })).toContainText('Нужны файлы вложений')
  await page.getByRole('combobox', { name: 'Раздел отчёта' }).click()
  await page.getByRole('option', { name: 'Термины таксономии · 1', exact: true }).click()
  const termTable = page.getByRole('table', { name: 'Термины таксономии', exact: true })
  await expect(termTable.getByRole('row', { name: /studio-import/ })).toContainText('Готово к импорту')

  const search = page.getByRole('textbox', { name: 'Поиск по заголовку, ID или пути' })
  await search.fill('studio IMPORT')
  await expect(reportRow).toBeVisible()
  const itemType = page.getByRole('combobox', { name: 'Тип материала' })
  await itemType.click()
  await page.getByRole('option', { name: 'Записи WordPress', exact: true }).click()
  await expect(page.getByText('Нет материалов по заданным фильтрам.')).toBeVisible()
  await expect(reportRow).toHaveCount(0)

  const downloadReport = async (mode: string, report: unknown) => {
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('button', { name: 'Скачать отчёт JSON' }).click(),
    ])
    expect(download.suggestedFilename()).toBe(`wordpress-import-studio-e2e-${mode}.json`)
    expect(JSON.parse(await readFile(await download.path(), 'utf8'))).toEqual(report)
  }
  await downloadReport('dry-run', dryRunReport)

  await sourceKey.fill('other-source')
  await expect(page.getByText('/studio-import-page', { exact: true })).toHaveCount(0)
  await sourceKey.fill('studio-e2e')
  await previewImport.click()
  await expect(applyImport).toBeEnabled()
  const firstSelection = reportRow.getByRole('checkbox')
  const secondSelection = reportTable.getByRole('row', { name: /Studio second page/ }).getByRole('checkbox')
  await expect(firstSelection).toBeChecked()
  await expect(secondSelection).toBeChecked()
  await search.fill('Studio second page')
  await page.getByRole('button', { name: 'Снять выбор с материалов по фильтру', exact: true }).click()
  await expect(page.getByText('Выбрано материалов: 1 из 2', { exact: true })).toBeVisible()
  await search.clear()
  await expect(firstSelection).toBeChecked()
  await expect(secondSelection).not.toBeChecked()
  const openImportHistory = page.getByRole('button', { name: 'История импорта', exact: true })
  await openImportHistory.click()
  await expect(page.getByText('Завершённых импортов пока нет.')).toBeVisible()
  await page.getByRole('button', { name: 'Вернуться к импорту', exact: true }).click()
  await expect(firstSelection).toBeChecked()
  await expect(secondSelection).not.toBeChecked()
  await firstSelection.uncheck()
  await expect(applyImport).toBeDisabled()
  await firstSelection.check()

  const [apply] = await Promise.all([importResponse(), applyImport.click()])
  expect(apply.ok()).toBeTruthy()
  const applyReport = await apply.json()
  expect(applyReport).toMatchObject({
    mode: 'apply',
    scope: 'selection',
    counts: { imported: 1 },
    items: [{ id: '99001', state: 'imported' }],
    taxonomy: { terms: [] },
  })
  await downloadReport('apply', applyReport)
  expect(await importedDrafts()).toEqual(['studio-import-page'])
  expect((await request.get('/studio-import-page')).status()).toBe(404)
  const firstDraft = await getDraft('studio-import-page')
  const originalForwardLink = 'href="https://wordpress.example/legacy/studio-second-page/"'
  const localBacklink = 'href="/studio-import-page#intro"'
  const richTextWith = (href: string) => expect.arrayContaining([expect.objectContaining({
    type: 'richText', data: { content: expect.stringContaining(href) },
  })])
  expect(firstDraft.blocks).toEqual(richTextWith(originalForwardLink))
  expect(firstDraft.blocks).toEqual(richTextWith('<h2 id="intro">Introduction</h2>'))

  const previewAgain = page.getByRole('button', { name: 'Повторить предпросмотр', exact: true })
  const [remaining] = await Promise.all([importResponse(), previewAgain.click()])
  expect(remaining.ok()).toBeTruthy()
  await expect(remaining.json()).resolves.toMatchObject({ mode: 'dry-run', counts: { already_imported: 1, planned: 1 } })
  await expect(reportRow.getByRole('checkbox')).toHaveCount(0)
  await expect(secondSelection).toBeChecked()
  const [secondApply] = await Promise.all([importResponse(), applyImport.click()])
  expect(secondApply.ok()).toBeTruthy()
  await expect(secondApply.json()).resolves.toMatchObject({ mode: 'apply', counts: { already_imported: 1, imported: 1 } })
  expect(await importedDrafts()).toEqual(['studio-import-page', 'studio-second-page'])
  const firstDraftAfterSecondImport = await getDraft('studio-import-page')
  expect(firstDraftAfterSecondImport.version).toBe(firstDraft.version)
  expect(firstDraftAfterSecondImport.blocks).toEqual(firstDraft.blocks)
  const secondDraft = await getDraft('studio-second-page')
  expect(secondDraft.blocks).toEqual(richTextWith(localBacklink))
  expect((await request.get('/studio-second-page')).status()).toBe(404)
  expect((await request.get('/api/v1/content/pages/studio-second-page')).status()).toBe(404)

  const historyTable = page.getByRole('table', { name: 'История импорта', exact: true })
  const runRows = historyTable.getByRole('row').filter({ hasText: 'studio-e2e' })
  await page.getByRole('button', { name: 'История этого источника', exact: true }).click()
  await expect(runRows).toHaveCount(2)
  await expect(sourceKey).toHaveValue('studio-e2e')
  await page.getByRole('button', { name: 'Вернуться к импорту', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Результат импорта', exact: true })).toBeVisible()
  const [replay] = await Promise.all([importResponse(), previewAgain.click()])
  expect(replay.ok()).toBeTruthy()
  await expect(replay.json()).resolves.toMatchObject({ mode: 'dry-run', counts: { already_imported: 2 } })
  expect(await importedDrafts()).toEqual(['studio-import-page', 'studio-second-page'])

  const csrf = await page.request.get('/api/v1/auth/csrf')
  expect(csrf.ok()).toBeTruthy()
  const { token } = await csrf.json() as components['schemas']['CsrfToken']
  const publish = await page.request.post(`/api/v1/admin/pages/${secondDraft.id}/publish`, {
    data: { version: secondDraft.version },
    headers: { 'X-CSRF-Token': token },
  })
  expect(publish.ok()).toBeTruthy()
  const publishTarget = await page.request.post(`/api/v1/admin/pages/${firstDraft.id}/publish`, {
    data: { version: firstDraft.version },
    headers: { 'X-CSRF-Token': token },
  })
  expect(publishTarget.ok()).toBeTruthy()
  const fragmentTarget = await request.get('/studio-import-page')
  expect(fragmentTarget.status()).toBe(200)
  expect(await fragmentTarget.text()).toContain('<h2 id="intro">Introduction</h2>')

  const publicImportedPage = await request.get('/studio-second-page')
  expect(publicImportedPage.status()).toBe(200)
  expect(await publicImportedPage.text()).toContain(localBacklink)
  const headlessImportedPage = await request.get('/api/v1/content/pages/studio-second-page')
  expect(headlessImportedPage.status()).toBe(200)
  await expect(headlessImportedPage.json()).resolves.toMatchObject({ blocks: richTextWith(localBacklink) })

  await page.reload()
  await openImportHistory.click()
  await expect(runRows).toHaveCount(2)
  await expect(runRows.first()).toContainText('Весь источник')
  await expect(runRows.getByRole('cell', { name: 'Файл WXR', exact: true })).toHaveCount(2)
  const selectiveRun = runRows.filter({ hasText: 'Выбранные материалы' })
  await expect(selectiveRun).toContainText('Импортировано как черновик')
  await selectiveRun.getByRole('button', { name: 'Открыть отчёт', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Отчёт завершённого импорта', exact: true })).toBeVisible()
  await expect(reportRow).toBeVisible()
  await downloadReport('apply', applyReport)
  const [pageEditor] = await Promise.all([
    page.context().waitForEvent('page'),
    reportRow.getByRole('link', { name: openDraftLabel }).click(),
  ])
  await expect(pageEditor).toHaveURL(new RegExp(`/admin/pages\\?draft=${firstDraft.id}$`))
  await expect(pageEditor.getByRole('heading', { name: 'Изменение страницы', exact: true })).toBeVisible()
  await expect(pageEditor.locator('input[value="Studio import page"]')).toBeVisible()
  await pageEditor.reload()
  await expect(pageEditor.locator('input[value="Studio import page"]')).toBeVisible()
  const importedHeading = pageEditor.locator('.mw-content h2', { hasText: 'Introduction' })
  await expect(importedHeading).toHaveAttribute('data-morfira-heading-anchor', 'intro')
  await importedHeading.click()
  await pageEditor.keyboard.press('End')
  await pageEditor.keyboard.insertText(' updated')
  await pageEditor.getByRole('button', { name: 'Сохранить ревизию', exact: true }).click()
  await expect.poll(async () => (await getDraft('studio-import-page')).blocks).toEqual(
    richTextWith('<h2 id="intro">Introduction updated</h2>'),
  )
  await pageEditor.close()
  await expect(reportRow).toBeVisible()
  await page.getByRole('button', { name: 'Вернуться к истории', exact: true }).click()
  await expect(runRows).toHaveCount(2)

  await selectiveRun.getByRole('button', { name: 'Открыть отчёт', exact: true }).click()
  await page.getByRole('button', { name: 'Продолжить импорт из этого источника', exact: true }).click()
  await expect(sourceKey).toHaveValue('studio-e2e')
  await expect(previewImport).toBeDisabled()
  await expect(applyImport).toHaveCount(0)
  await wxrUpload.setInputFiles(studioExport)
  const [resumed] = await Promise.all([importResponse(), previewImport.click()])
  expect(resumed.ok()).toBeTruthy()
  await expect(resumed.json()).resolves.toMatchObject({ mode: 'dry-run', counts: { already_imported: 2 } })
  expect(await importedDrafts()).toEqual(['studio-import-page', 'studio-second-page'])

  await sourceKey.fill('studio-e2e-post')
  await page.getByLabel('Файл WXR', { exact: true }).setInputFiles({
    name: 'studio-post.xml',
    mimeType: 'application/xml',
    buffer: Buffer.from(`<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><wp:wxr_version>1.2</wp:wxr_version>
      <item><title>Studio imported post</title><wp:post_id>99004</wp:post_id><wp:post_name>studio-imported-post</wp:post_name>
      <wp:post_type>post</wp:post_type><wp:status>draft</wp:status></item></channel></rss>`),
  })
  const [postPlan] = await Promise.all([importResponse(), previewImport.click()])
  expect(postPlan.ok()).toBeTruthy()
  await expect(postPlan.json()).resolves.toMatchObject({ mode: 'dry-run', counts: { planned: 1 } })
  const [postApply] = await Promise.all([importResponse(), applyImport.click()])
  expect(postApply.ok()).toBeTruthy()
  const postReport = await postApply.json() as components['schemas']['WordPressImportReport']
  const postDraft = postReport.items[0]?.draft
  if (postDraft?.kind !== 'entry') throw new Error('The imported post did not return an entry draft reference.')
  const [entryEditor] = await Promise.all([
    page.context().waitForEvent('page'),
    reportTable.getByRole('row', { name: /Studio imported post/ }).getByRole('link', { name: openDraftLabel }).click(),
  ])
  await expect(entryEditor).toHaveURL(new RegExp(`/admin/entries\\?draft=${postDraft.id}&type=${postDraft.contentTypeId}$`))
  await expect(entryEditor.getByRole('heading', { name: 'Изменение материала', exact: true })).toBeVisible()
  await expect(entryEditor.getByRole('textbox', { name: 'Заголовок', exact: true })).toHaveValue('Studio imported post')
  await entryEditor.reload()
  await expect(entryEditor.getByRole('textbox', { name: 'Заголовок', exact: true })).toHaveValue('Studio imported post')
  await entryEditor.close()
})
