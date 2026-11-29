import { useEffect, useId, useRef, useState } from 'react'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import type { MessageKey } from '../../i18n/messages'
import {
  Alert, Button, Chip, Dialog, DialogActions, DialogContent, DialogTitle, Stack,
  Table, TableBody, TableCell, TableContainer, TableHead, TableRow, Typography,
} from '../../ui'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import {
  getRemoteExtensionCatalog, installRemoteExtension, RemoteExtensionCatalogError,
  type Extension, type RemoteExtensionCatalogResponse,
} from './api'

type Item = RemoteExtensionCatalogResponse['items'][number]

const stateLabels = { available: 'Ready to install', installed: 'Extension installed', conflict: 'Extension conflict' } as const satisfies Record<Item['state'], MessageKey>
const stateColors = { available: 'default', installed: 'success', conflict: 'warning' } as const

interface RemoteExtensionCatalogProps {
  disabled: boolean
  onInstalled: (extension: Extension) => void
}

export function RemoteExtensionCatalog({ disabled, onInstalled }: RemoteExtensionCatalogProps) {
  const { t } = useAdminLocale()
  const [open, setOpen] = useState(false)

  return (
    <>
      <Button variant="outlined" sx={{ alignSelf: 'flex-start' }} disabled={disabled} onClick={() => setOpen(true)}>
        {t('Browse extension catalog')}
      </Button>
      {open && <RemoteExtensionCatalogDialog onClose={() => setOpen(false)} onInstalled={onInstalled} />}
    </>
  )
}

function RemoteExtensionCatalogDialog({ onClose, onInstalled }: { onClose: () => void; onInstalled: RemoteExtensionCatalogProps['onInstalled'] }) {
  const { errorMessage, t } = useAdminLocale()
  const titleId = useId()
  const [catalog, setCatalog] = useState<RemoteExtensionCatalogResponse | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)
  const [installed, setInstalled] = useState<Extension | null>(null)
  const [installingId, setInstallingId] = useState<string | null>(null)
  const [stale, setStale] = useState(false)
  const request = useRef<AbortController | null>(null)
  const loading = catalog === null && error === null

  useEffect(() => scheduleAbortableLoad((signal) => {
    getRemoteExtensionCatalog(signal).then(
      (result) => { if (!signal.aborted) setCatalog(result) },
      (reason: unknown) => {
        if (signal.aborted) return
        setError(isUnavailable(reason)
          ? t('The remote extension catalog is unavailable. Try refreshing it.')
          : errorMessage(reason, 'Could not load the remote extension catalog.'))
      },
    )
  }), [reload])

  useEffect(() => () => request.current?.abort(), [])

  function refresh() {
    setCatalog(null)
    setError(null)
    setStale(false)
    setReload((previous) => previous + 1)
  }

  async function install(item: Item) {
    if (item.state !== 'available' || stale || request.current) return
    const controller = new AbortController()
    request.current = controller
    setInstallingId(item.extension.id)
    setError(null)
    setInstalled(null)
    try {
      const extension = await installRemoteExtension({ id: item.extension.id, sha256: item.sha256 }, controller.signal)
      if (controller.signal.aborted) return
      setInstalled(extension)
      onInstalled(extension)
      setCatalog((current) => current && {
        ...current,
        items: current.items.map((entry) => entry.extension.id === item.extension.id
          ? { ...entry, extension, state: 'installed' }
          : entry),
      })
    } catch (reason) {
      if (controller.signal.aborted) return
      if (reason instanceof RemoteExtensionCatalogError && (reason.status === 409 || reason.status === 404)) {
        setStale(true)
        setError(t('This catalog extension changed or conflicts with an installed package. Refresh the catalog before retrying.'))
      } else if (isUnavailable(reason)) {
        setError(t('The remote extension catalog is unavailable. Try refreshing it.'))
      } else {
        setError(errorMessage(reason, 'Could not install the extension from the catalog.'))
      }
    } finally {
      request.current = null
      if (!controller.signal.aborted) setInstallingId(null)
    }
  }

  return (
    <Dialog open fullWidth maxWidth="md" aria-labelledby={titleId} onClose={() => { if (installingId === null) onClose() }}>
      <DialogTitle id={titleId}>{t('Extension catalog')}</DialogTitle>
      <DialogContent>
        <Stack spacing={2}>
          {loading && <Typography role="status" color="text.secondary">{t('Loading the extension catalog…')}</Typography>}
          {error && <Alert severity="error">{error}</Alert>}
          {installed && <Alert severity="success">{t('Extension “{{name}}” was installed.', { name: installed.name })}</Alert>}
          {catalog && !catalog.configured && (
            <Alert severity="info">{t('A remote extension catalog has not been configured for this site.')}</Alert>
          )}
          {catalog?.configured && catalog.items.length === 0 && (
            <Typography color="text.secondary">{t('The extension catalog is empty.')}</Typography>
          )}
          {catalog?.configured && catalog.items.length > 0 && (
            <TableContainer>
              <Table size="small" aria-label={t('Extension catalog')}>
                <TableHead>
                  <TableRow>
                    <TableCell>{t('Extension')}</TableCell>
                    <TableCell>{t('Capabilities')}</TableCell>
                    <TableCell>{t('Status')}</TableCell>
                    <TableCell />
                  </TableRow>
                </TableHead>
                <TableBody>
                  {catalog.items.map((item) => (
                    <TableRow key={item.extension.id}>
                      <TableCell component="th" scope="row">
                        <Typography variant="body2">{item.extension.name}</Typography>
                        <Typography variant="caption" color="text.secondary">{item.extension.id} · {item.extension.version}</Typography>
                      </TableCell>
                      <TableCell>
                        <Stack direction="row" useFlexGap sx={{ gap: 0.5, flexWrap: 'wrap' }}>
                          {item.extension.capabilities.map((capability) => (
                            <Chip key={capability} size="small" variant="outlined" label={capability === 'theme.provide' ? t('Theme bundle') : capability} />
                          ))}
                        </Stack>
                      </TableCell>
                      <TableCell><Chip size="small" color={stateColors[item.state]} label={t(stateLabels[item.state])} /></TableCell>
                      <TableCell align="right">
                        {item.state === 'available' && (
                          <Button size="small" disabled={installingId !== null || stale} onClick={() => void install(item)}>
                            {installingId === item.extension.id ? t('Installing extension…') : t('Install extension')}
                          </Button>
                        )}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </TableContainer>
          )}
        </Stack>
      </DialogContent>
      <DialogActions>
        <Button disabled={loading || installingId !== null} onClick={refresh}>{t('Refresh catalog')}</Button>
        <Button disabled={installingId !== null} onClick={onClose}>{t('Close')}</Button>
      </DialogActions>
    </Dialog>
  )
}

function isUnavailable(reason: unknown): boolean {
  return reason instanceof RemoteExtensionCatalogError && (reason.status === 502 || reason.status === 503)
}
