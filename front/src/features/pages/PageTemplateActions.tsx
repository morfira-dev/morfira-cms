import { useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import {
  Alert, Button, Dialog, DialogActions, DialogContent, DialogTitle, Stack,
  Table, TableBody, TableCell, TableContainer, TableHead, TableRow, TextField, Typography,
} from '../../ui'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import { createPageTemplate, getPageTemplates, PageTemplateConflict, type PageTemplate } from './pageTemplatesApi'

interface PageTemplatePickerProps {
  selected: PageTemplate | null
  disabled: boolean
  onSelect: (template: PageTemplate | null) => void
}

export function PageTemplatePicker({ selected, disabled, onSelect }: PageTemplatePickerProps) {
  const { t } = useAdminLocale()
  const [open, setOpen] = useState(false)

  return (
    <Stack direction="row" useFlexGap sx={{ mt: 1, gap: 1, flexWrap: 'wrap', alignItems: 'center' }}>
      <Button type="button" variant="outlined" disabled={disabled} onClick={() => setOpen(true)}>{t('Choose page template')}</Button>
      {selected && (
        <>
          <Typography variant="body2">{t('Page template: {{name}}', { name: selected.name })}</Typography>
          <Button type="button" size="small" disabled={disabled} onClick={() => onSelect(null)}>{t('Clear template')}</Button>
        </>
      )}
      {open && <PageTemplateListDialog onClose={() => setOpen(false)} onSelect={(template) => { onSelect(template); setOpen(false) }} />}
    </Stack>
  )
}

function PageTemplateListDialog({ onClose, onSelect }: { onClose: () => void; onSelect: (template: PageTemplate) => void }) {
  const { errorMessage, t } = useAdminLocale()
  const titleId = useId()
  const [reload, setReload] = useState(0)
  const [items, setItems] = useState<PageTemplate[] | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => scheduleAbortableLoad((signal) => {
    getPageTemplates(signal).then(
      (templates) => { if (!signal.aborted) setItems(templates) },
      (reason: unknown) => { if (!signal.aborted) setError(errorMessage(reason, 'Could not load page templates.')) },
    )
  }), [reload])

  return (
    <Dialog open onClose={onClose} fullWidth maxWidth="sm" aria-labelledby={titleId}>
      <DialogTitle id={titleId}>{t('Page templates')}</DialogTitle>
      <DialogContent>
        {!items && !error && <Typography role="status" color="text.secondary">{t('Loading page templates…')}</Typography>}
        {error && (
          <Alert severity="error" action={<Button onClick={() => { setError(null); setReload((value) => value + 1) }}>{t('Retry')}</Button>}>
            {error}
          </Alert>
        )}
        {items?.length === 0 && <Typography color="text.secondary">{t('Save a draft as a page template to start a library.')}</Typography>}
        {items && items.length > 0 && (
          <TableContainer>
            <Table size="small" aria-label={t('Page templates')}>
              <TableHead>
                <TableRow><TableCell>{t('Template')}</TableCell><TableCell>{t('Locale')}</TableCell><TableCell /></TableRow>
              </TableHead>
              <TableBody>
                {items.map((item) => (
                  <TableRow key={item.id}>
                    <TableCell component="th" scope="row">
                      <Typography variant="body2">{item.name}</Typography>
                      <Typography variant="caption" color="text.secondary">
                        {t('{{count}} blocks · {{theme}} / {{template}}', { count: item.blockCount, theme: item.layout.theme, template: item.layout.template })}
                      </Typography>
                    </TableCell>
                    <TableCell>{item.sourceLocale}</TableCell>
                    <TableCell align="right"><Button size="small" onClick={() => onSelect(item)}>{t('Use template')}</Button></TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </TableContainer>
        )}
      </DialogContent>
      <DialogActions><Button onClick={onClose}>{t('Close')}</Button></DialogActions>
    </Dialog>
  )
}

export function SavePageTemplate({ pageId, sourceVersion, disabled }: { pageId: string; sourceVersion: number; disabled: boolean }) {
  const { t, errorMessage } = useAdminLocale()
  const titleId = useId()
  const [open, setOpen] = useState(false)
  const [name, setName] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState<PageTemplate | null>(null)
  const [saving, setSaving] = useState(false)
  const pendingRequest = useRef<AbortController | null>(null)
  const templateName = name.trim()
  const nameTooLong = Array.from(templateName).length > 120

  useEffect(() => () => pendingRequest.current?.abort(), [])

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    event.stopPropagation()
    if (disabled || !templateName || nameTooLong || pendingRequest.current) return
    const controller = new AbortController()
    pendingRequest.current = controller
    setError(null)
    setSaving(true)
    try {
      const template = await createPageTemplate({ name: templateName, sourcePageId: pageId, sourceVersion }, controller.signal)
      if (controller.signal.aborted) return
      setSaved(template)
      setOpen(false)
      setName('')
    } catch (reason) {
      if (controller.signal.aborted) return
      setError(reason instanceof PageTemplateConflict
        ? errorMessage(reason, 'The template name is in use or the saved revision has changed.')
        : errorMessage(reason, 'Could not save the page template.'))
    } finally {
      pendingRequest.current = null
      if (!controller.signal.aborted) setSaving(false)
    }
  }

  return (
    <Stack spacing={1} sx={{ alignItems: 'flex-start' }}>
      <Button
        type="button" variant="outlined" disabled={disabled}
        onClick={() => { setOpen(true); setSaved(null); setError(null); setName('') }}
      >
        {t('Save as page template')}
      </Button>
      {saved && <Alert severity="success">{t('Page template “{{name}}” was saved.', { name: saved.name })}</Alert>}
      {open && (
        <Dialog open onClose={() => { if (!saving) setOpen(false) }} fullWidth maxWidth="xs" aria-labelledby={titleId}>
          <Stack component="form" onSubmit={save}>
            <DialogTitle id={titleId}>{t('Save as page template')}</DialogTitle>
            <DialogContent>
              <Stack spacing={2} sx={{ pt: 1 }}>
                {error && <Alert severity="error">{error}</Alert>}
                <TextField
                  autoFocus fullWidth required
                  label={t('Template name')}
                  value={name}
                  disabled={saving}
                  error={nameTooLong}
                  helperText={nameTooLong ? t('Use at most 120 characters for the template name.') : undefined}
                  onChange={(event) => setName(event.target.value)}
                />
              </Stack>
            </DialogContent>
            <DialogActions>
              <Button type="button" disabled={saving} onClick={() => setOpen(false)}>{t('Cancel')}</Button>
              <Button type="submit" variant="contained" disabled={disabled || saving || !templateName || nameTooLong}>
                {saving ? t('Saving…') : t('Save template')}
              </Button>
            </DialogActions>
          </Stack>
        </Dialog>
      )}
    </Stack>
  )
}
