import { useEffect, useState } from 'react'
import { Alert, Card, CardContent, Chip, CircularProgress, Stack, Typography } from '../../ui'
import { getExtensions, type Extension } from './api'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import { RemoteExtensionCatalog } from './RemoteExtensionCatalog'

export function ExtensionsWorkspace() {
  const { errorMessage, t } = useAdminLocale()
  const [items, setItems] = useState<Extension[]>([])
  const [apiVersion, setApiVersion] = useState<number>()
  const [failure, setFailure] = useState<{ error: unknown } | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => scheduleAbortableLoad((signal) => {
    getExtensions(signal)
      .then((catalog) => {
        if (!signal.aborted) {
          setItems(catalog.items)
          setApiVersion(catalog.apiVersion)
        }
      })
      .catch((reason: unknown) => {
        if (!signal.aborted) setFailure({ error: reason })
      })
      .finally(() => { if (!signal.aborted) setLoading(false) })
  }), [])

  function showInstalled(extension: Extension) {
    setItems((current) => current.some((item) => item.id === extension.id)
      ? current.map((item) => item.id === extension.id ? extension : item)
      : [...current, extension])
  }

  return <Stack spacing={3}>
    <div><Typography component="h1" variant="h1">{t('Extensions')}</Typography><Typography color="text.secondary" sx={{ mt: .75 }}>{t('Installed packages using extension API v{{version}}.', { version: apiVersion ?? '…' })}</Typography></div>
    <RemoteExtensionCatalog disabled={loading} onInstalled={showInstalled} />
    {failure && <Alert severity="error">{errorMessage(failure.error, 'Could not load extensions.')}</Alert>}
    {loading ? <CircularProgress size={28} /> : items.map((extension) => <Card key={extension.id} variant="outlined"><CardContent><Stack spacing={1}><Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}><Typography variant="h6">{extension.name}</Typography><Chip size="small" color="success" label={extension.status === 'enabled' ? t('enabled') : extension.status} /></Stack><Typography color="text.secondary">{extension.id} · {extension.version} · {extension.provider}</Typography><Stack direction="row" spacing={1}>{extension.capabilities.map((capability) => <Chip key={capability} size="small" variant="outlined" label={capability} />)}</Stack></Stack></CardContent></Card>)}
  </Stack>
}
