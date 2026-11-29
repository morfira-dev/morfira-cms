import { useEffect, useId, useRef, useState } from 'react'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import type { MessageKey } from '../../i18n/messages'
import {
  Alert, Button, Chip, Dialog, DialogActions, DialogContent, DialogTitle, Stack,
  Table, TableBody, TableCell, TableContainer, TableHead, TableRow, Typography,
} from '../../ui'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import {
  getRemoteThemeCatalog, installRemoteTheme, RemoteThemeCatalogError,
  type RemoteThemeCatalogResponse, type Theme,
} from '../pages/catalogApi'

type Item = RemoteThemeCatalogResponse['items'][number]

const stateLabels = { available: 'Available', installed: 'Installed', conflict: 'Theme conflict' } as const satisfies Record<Item['state'], MessageKey>
const stateColors = { available: 'default', installed: 'success', conflict: 'warning' } as const

export function RemoteThemeCatalog() {
  const { t } = useAdminLocale()
  const [open, setOpen] = useState(false)

  return (
    <>
      <Button variant="outlined" sx={{ alignSelf: 'flex-start' }} onClick={() => setOpen(true)}>{t('Browse theme catalog')}</Button>
      {open && <RemoteThemeCatalogDialog onClose={() => setOpen(false)} />}
    </>
  )
}

function RemoteThemeCatalogDialog({ onClose }: { onClose: () => void }) {
  const { errorMessage, t } = useAdminLocale()
  const titleId = useId()
  const [catalog, setCatalog] = useState<RemoteThemeCatalogResponse | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)
  const [installed, setInstalled] = useState<Theme | null>(null)
  const [installingId, setInstallingId] = useState<string | null>(null)
  const [stale, setStale] = useState(false)
  const request = useRef<AbortController | null>(null)
  const loading = catalog === null && error === null

  useEffect(() => scheduleAbortableLoad((signal) => {
    getRemoteThemeCatalog(signal).then(
      (result) => { if (!signal.aborted) setCatalog(result) },
      (reason: unknown) => {
        if (signal.aborted) return
        if (isUnavailable(reason)) setError(t('The remote theme catalog is unavailable. Try refreshing it.'))
        else setError(errorMessage(reason, 'Could not load the remote theme catalog.'))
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
    setInstallingId(item.theme.id)
    setError(null)
    setInstalled(null)
    try {
      const theme = await installRemoteTheme({ id: item.theme.id, sha256: item.sha256 }, controller.signal)
      if (controller.signal.aborted) return
      setInstalled(theme)
      setCatalog((current) => current && {
        ...current,
        items: current.items.map((entry) => entry.theme.id === item.theme.id
          ? { ...entry, theme, state: 'installed' }
          : entry),
      })
    } catch (reason) {
      if (controller.signal.aborted) return
      if (reason instanceof RemoteThemeCatalogError && (reason.status === 409 || reason.status === 404)) {
        setStale(true)
        setError(t('This catalog item changed or conflicts with an installed theme. Refresh the catalog before retrying.'))
      } else if (isUnavailable(reason)) {
        setError(t('The remote theme catalog is unavailable. Try refreshing it.'))
      } else {
        setError(errorMessage(reason, 'Could not install the theme from the catalog.'))
      }
    } finally {
      request.current = null
      if (!controller.signal.aborted) setInstallingId(null)
    }
  }

  return (
    <Dialog
      open fullWidth maxWidth="md" aria-labelledby={titleId}
      onClose={() => { if (installingId === null) onClose() }}
    >
      <DialogTitle id={titleId}>{t('Theme catalog')}</DialogTitle>
      <DialogContent>
        <Stack spacing={2}>
          {loading && <Typography role="status" color="text.secondary">{t('Loading the theme catalog…')}</Typography>}
          {error && <Alert severity="error">{error}</Alert>}
          {installed && <Alert severity="success">{t('Theme “{{name}}” is ready to select in Pages.', { name: installed.name })}</Alert>}
          {catalog && !catalog.configured && (
            <Alert severity="info">{t('A remote theme catalog has not been configured for this site.')}</Alert>
          )}
          {catalog?.configured && catalog.items.length === 0 && (
            <Typography color="text.secondary">{t('The theme catalog is empty.')}</Typography>
          )}
          {catalog?.configured && catalog.items.length > 0 && (
            <TableContainer>
              <Table size="small" aria-label={t('Theme catalog')}>
                <TableHead>
                  <TableRow>
                    <TableCell>{t('Theme')}</TableCell>
                    <TableCell>{t('Status')}</TableCell>
                    <TableCell />
                  </TableRow>
                </TableHead>
                <TableBody>
                  {catalog.items.map((item) => (
                    <TableRow key={item.theme.id}>
                      <TableCell component="th" scope="row">
                        <Typography variant="body2">{item.theme.name}</Typography>
                        <Typography variant="caption" color="text.secondary">{item.theme.id} · {item.theme.version}</Typography>
                      </TableCell>
                      <TableCell><Chip size="small" color={stateColors[item.state]} label={t(stateLabels[item.state])} /></TableCell>
                      <TableCell align="right">
                        {item.state === 'available' && (
                          <Button size="small" disabled={installingId !== null || stale} onClick={() => void install(item)}>
                            {installingId === item.theme.id ? t('Installing theme…') : t('Install theme')}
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
  return reason instanceof RemoteThemeCatalogError && (reason.status === 502 || reason.status === 503)
}
