import { useEffect, useRef, useState, type ChangeEvent } from 'react'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import { Alert, Button, Card, CardContent, Stack, TextField, Typography } from '../../ui'
import { installTheme, ThemeInstallError, type InstallThemeRequest, type Theme } from '../pages/catalogApi'
import { parseThemeManifest, themeManifestMaxBytes } from './themeManifest'
import { RemoteThemeCatalog } from './RemoteThemeCatalog'

export function ThemeInstaller() {
  const { errorMessage, t } = useAdminLocale()
  const [selected, setSelected] = useState<{ filename: string; manifest: InstallThemeRequest } | null>(null)
  const [installed, setInstalled] = useState<Theme | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [reading, setReading] = useState(false)
  const [installing, setInstalling] = useState(false)
  const selectionRevision = useRef(0)
  const request = useRef<AbortController | null>(null)

  useEffect(() => () => {
    selectionRevision.current += 1
    request.current?.abort()
  }, [])

  async function readManifest(event: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) {
    const input = event.currentTarget
    if (!(input instanceof HTMLInputElement)) return
    const file = input.files?.[0]
    input.value = ''
    const revision = ++selectionRevision.current
    setSelected(null)
    setInstalled(null)
    setError(null)
    setReading(false)
    if (!file) return
    if (file.size > themeManifestMaxBytes) {
      setError(t('The theme file must be 16 KiB or smaller.'))
      return
    }

    setReading(true)
    try {
      const manifest = parseThemeManifest(await file.text())
      if (revision !== selectionRevision.current) return
      if (manifest) setSelected({ filename: file.name, manifest })
      else setError(t('The theme manifest must contain the listed fields and valid palette colors.'))
    } catch (reason) {
      if (revision === selectionRevision.current) {
        setError(reason instanceof SyntaxError ? t('The theme file contains invalid JSON.') : t('Could not read the theme file.'))
      }
    } finally {
      if (revision === selectionRevision.current) setReading(false)
    }
  }

  async function submit() {
    if (!selected || request.current) return
    const controller = new AbortController()
    request.current = controller
    setInstalling(true)
    setError(null)
    try {
      const result = await installTheme(selected.manifest, controller.signal)
      if (controller.signal.aborted) return
      setInstalled(result)
      setSelected(null)
    } catch (reason) {
      if (controller.signal.aborted) return
      setError(reason instanceof ThemeInstallError && reason.status === 409
        ? errorMessage(reason, 'The theme ID is reserved or already used by a different manifest.')
        : errorMessage(reason, 'Could not install the theme. Check the manifest fields and try again.'))
    } finally {
      request.current = null
      if (!controller.signal.aborted) setInstalling(false)
    }
  }

  return (
    <Card variant="outlined">
      <CardContent>
        <Stack spacing={2} sx={{ maxWidth: 680 }}>
          <div>
            <Typography variant="h6">{t('Theme installation')}</Typography>
            <Typography variant="body2" color="text.secondary">
              {t('Use a JSON file up to 16 KiB with formatVersion 1, id, name, version, and palette colors background, surface, text, and accent in #RRGGBB format.')}
            </Typography>
          </div>
          <RemoteThemeCatalog />
          <TextField
            type="file"
            label={t('Theme JSON file')}
            disabled={installing}
            onChange={(event) => void readManifest(event)}
            slotProps={{ inputLabel: { shrink: true }, htmlInput: { accept: '.json,application/json' } }}
          />
          {reading && <Typography role="status">{t('Reading the theme file…')}</Typography>}
          {selected && (
            <Stack sx={{ overflowWrap: 'anywhere' }}>
              <Typography variant="body2" color="text.secondary">{selected.filename}</Typography>
              <Typography variant="body2">{selected.manifest.name} · {selected.manifest.id} · {selected.manifest.version}</Typography>
            </Stack>
          )}
          {error && <Alert severity="error">{error}</Alert>}
          {installed && <Alert severity="success">{t('Theme “{{name}}” is ready to select in Pages.', { name: installed.name })}</Alert>}
          <Button variant="contained" disabled={!selected || reading || installing} sx={{ alignSelf: 'flex-start' }} onClick={() => void submit()}>
            {installing ? t('Installing theme…') : t('Install theme')}
          </Button>
        </Stack>
      </CardContent>
    </Card>
  )
}
