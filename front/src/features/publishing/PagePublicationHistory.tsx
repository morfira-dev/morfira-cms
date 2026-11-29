import { useEffect, useId, useState } from 'react'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import {
  Alert, Button, Chip, Dialog, DialogActions, DialogContent, DialogTitle, Stack,
  Table, TableBody, TableCell, TableContainer, TableHead, TableRow, Typography,
} from '../../ui'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import { listPagePublicationHistory, type PagePublicationHistoryCollection } from './api'

const pageSize = 25

interface PagePublicationHistoryProps {
  pageId: string
  publicSiteUrl: string
}

export function PagePublicationHistory({ pageId, publicSiteUrl }: PagePublicationHistoryProps) {
  const { t } = useAdminLocale()
  const [open, setOpen] = useState(false)

  return (
    <>
      <Button variant="outlined" sx={{ alignSelf: 'flex-start' }} onClick={() => setOpen(true)}>
        {t('Publication history')}
      </Button>
      {open && <PagePublicationHistoryDialog pageId={pageId} publicSiteUrl={publicSiteUrl} onClose={() => setOpen(false)} />}
    </>
  )
}

function PagePublicationHistoryDialog({ pageId, publicSiteUrl, onClose }: PagePublicationHistoryProps & { onClose: () => void }) {
  const { errorMessage, formatDateTime, t } = useAdminLocale()
  const titleId = useId()
  const [offset, setOffset] = useState(0)
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState<{ data: PagePublicationHistoryCollection } | { error: unknown } | null>(null)
  const historyPage = result && 'data' in result ? result.data : null

  useEffect(() => scheduleAbortableLoad((signal) => {
    listPagePublicationHistory(pageId, { limit: pageSize, offset }, signal).then(
      (data) => { if (!signal.aborted) setResult({ data }) },
      (error: unknown) => { if (!signal.aborted) setResult({ error }) },
    )
  }), [attempt, offset, pageId])

  function changePage(next: number) {
    setResult(null)
    setOffset(next)
  }

  return (
    <Dialog open fullWidth maxWidth="md" aria-labelledby={titleId} onClose={onClose}>
      <DialogTitle id={titleId}>{t('Publication history')}</DialogTitle>
      <DialogContent>
        <Stack spacing={2}>
          {!result && <Typography role="status" color="text.secondary">{t('Loading publication history…')}</Typography>}
          {result && 'error' in result && (
            <Alert severity="error" action={(
              <Button color="inherit" onClick={() => { setResult(null); setAttempt((previous) => previous + 1) }}>
                {t('Retry')}
              </Button>
            )}>
              {errorMessage(result.error, 'Could not load publication history.')}
            </Alert>
          )}
          {historyPage && historyPage.items.length === 0 && (
            <Typography color="text.secondary">{t('No publication snapshots to show.')}</Typography>
          )}
          {historyPage && historyPage.items.length > 0 && (
            <TableContainer>
              <Table size="small" aria-label={t('Publication history')}>
                <TableHead>
                  <TableRow>
                    <TableCell>{t('Title')}</TableCell>
                    <TableCell>{t('Draft revision')}</TableCell>
                    <TableCell>{t('Locale')}</TableCell>
                    <TableCell>{t('Public URL')}</TableCell>
                    <TableCell>{t('Published at')}</TableCell>
                    <TableCell>{t('Status')}</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {historyPage.items.map((item) => (
                    <TableRow key={item.snapshotId}>
                      <TableCell component="th" scope="row">{item.title}</TableCell>
                      <TableCell>{item.sourceRevision}</TableCell>
                      <TableCell>{item.locale}</TableCell>
                      <TableCell sx={{ overflowWrap: 'anywhere' }}>
                        {item.active ? (
                          <a
                            href={`${publicSiteUrl}${item.url}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label={t('Open the published page')}
                          >
                            {item.url}
                          </a>
                        ) : item.url}
                      </TableCell>
                      <TableCell>{formatDateTime(item.publishedAt)}</TableCell>
                      <TableCell>
                        <Chip
                          size="small"
                          color={item.active ? 'success' : 'default'}
                          label={t(item.active ? 'Active publication' : 'Historical snapshot')}
                        />
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </TableContainer>
          )}
          {(offset > 0 || historyPage?.hasMore) && (
            <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap' }}>
              <Button disabled={offset === 0 || !result} onClick={() => changePage(offset - pageSize)}>
                {t('Previous publication history page')}
              </Button>
              <Typography variant="body2">{t('Page {{page}}', { page: offset / pageSize + 1 })}</Typography>
              <Button disabled={!historyPage?.hasMore} onClick={() => changePage(offset + pageSize)}>
                {t('Next publication history page')}
              </Button>
            </Stack>
          )}
        </Stack>
      </DialogContent>
      <DialogActions><Button onClick={onClose}>{t('Close')}</Button></DialogActions>
    </Dialog>
  )
}
