import { useEffect, useId, useMemo, useState } from 'react'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import {
  Alert, Button, Chip, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, Stack,
  Table, TableBody, TableCell, TableContainer, TableHead, TableRow, TextField, Typography,
} from '../../ui'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import { listPagePublicationSchedules, type PagePublicationScheduleCollection, type PublicationSchedule } from './api'

const pageSize = 25
const statuses = ['pending', 'completed', 'failed', 'cancelled'] as const satisfies readonly PublicationSchedule['status'][]
const statusColors = { pending: 'warning', completed: 'success', failed: 'error', cancelled: 'default' } as const

interface PagePublicationSchedulesDialogProps {
  pages: readonly { id: string; title: string }[]
  onClose: () => void
}

export function PagePublicationSchedulesDialog({ pages, onClose }: PagePublicationSchedulesDialogProps) {
  const { errorMessage, formatDateTime, t } = useAdminLocale()
  const titleId = useId()
  const [status, setStatus] = useState<PublicationSchedule['status'] | ''>('pending')
  const [offset, setOffset] = useState(0)
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState<{ data: PagePublicationScheduleCollection } | { error: unknown } | null>(null)
  const titles = useMemo(() => new Map(pages.map((page) => [page.id, page.title])), [pages])
  const schedulePage = result && 'data' in result ? result.data : null

  useEffect(() => scheduleAbortableLoad((signal) => {
    listPagePublicationSchedules({ status: status || undefined, limit: pageSize, offset }, signal).then(
      (data) => { if (!signal.aborted) setResult({ data }) },
      (error: unknown) => { if (!signal.aborted) setResult({ error }) },
    )
  }), [attempt, offset, status])

  function changeStatus(next: PublicationSchedule['status'] | '') {
    if (next === status) return
    setResult(null)
    setOffset(0)
    setStatus(next)
  }

  function changePage(next: number) {
    setResult(null)
    setOffset(next)
  }

  return (
    <Dialog open fullWidth maxWidth="lg" aria-labelledby={titleId} onClose={onClose}>
      <DialogTitle id={titleId}>{t('Publication schedules')}</DialogTitle>
      <DialogContent>
        <Stack spacing={2} sx={{ pt: 1 }}>
          <TextField
            select
            label={t('Schedule status')}
            value={status}
            onChange={(event) => changeStatus(event.target.value as PublicationSchedule['status'] | '')}
            sx={{ alignSelf: 'flex-start', minWidth: 200 }}
          >
            <MenuItem value="">{t('All statuses')}</MenuItem>
            {statuses.map((value) => <MenuItem key={value} value={value}>{t(value)}</MenuItem>)}
          </TextField>
          {!result && <Typography role="status" color="text.secondary">{t('Loading publication schedules…')}</Typography>}
          {result && 'error' in result && (
            <Alert severity="error" action={(
              <Button color="inherit" onClick={() => { setResult(null); setAttempt((previous) => previous + 1) }}>
                {t('Retry')}
              </Button>
            )}>
              {errorMessage(result.error, 'Could not load publication schedules.')}
            </Alert>
          )}
          {schedulePage && schedulePage.items.length === 0 && (
            <Typography color="text.secondary">{t('No publication schedules match this filter.')}</Typography>
          )}
          {schedulePage && schedulePage.items.length > 0 && (
            <TableContainer>
              <Table size="small" aria-label={t('Publication schedules')}>
                <TableHead>
                  <TableRow>
                    <TableCell>{t('Draft page')}</TableCell>
                    <TableCell>{t('Draft revision')}</TableCell>
                    <TableCell>{t('Publish at')}</TableCell>
                    <TableCell>{t('Schedule status')}</TableCell>
                    <TableCell>{t('Failure reason')}</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {schedulePage.items.map((item) => {
                    const title = titles.get(item.targetId)
                    return (
                      <TableRow key={item.id}>
                        <TableCell component="th" scope="row">
                          <Stack sx={{ alignItems: 'flex-start' }}>
                            <Typography variant="body2">{title ?? item.targetId}</Typography>
                            {title !== undefined && (
                              <Button
                                component="a"
                                href={`/admin/pages?draft=${encodeURIComponent(item.targetId)}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                size="small"
                                sx={{ px: 0, textAlign: 'left' }}
                              >
                                {t('Open draft in a new tab')}
                              </Button>
                            )}
                            {item.pageReviewId && (
                              <Button
                                component="a"
                                href={`/_preview/page-reviews/${encodeURIComponent(item.pageReviewId)}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                size="small"
                                sx={{ px: 0, textAlign: 'left' }}
                              >
                                {t('Preview submitted revision')}
                              </Button>
                            )}
                          </Stack>
                        </TableCell>
                        <TableCell>{item.sourceVersion}</TableCell>
                        <TableCell>{formatDateTime(item.scheduledAt)}</TableCell>
                        <TableCell><Chip size="small" label={t(item.status)} color={statusColors[item.status]} /></TableCell>
                        <TableCell sx={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{item.failureReason}</TableCell>
                      </TableRow>
                    )
                  })}
                </TableBody>
              </Table>
            </TableContainer>
          )}
          {(offset > 0 || schedulePage?.hasMore) && (
            <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap' }}>
              <Button disabled={offset === 0 || !result} onClick={() => changePage(offset - pageSize)}>
                {t('Previous schedules page')}
              </Button>
              <Typography variant="body2">{t('Page {{page}}', { page: offset / pageSize + 1 })}</Typography>
              <Button disabled={!schedulePage?.hasMore} onClick={() => changePage(offset + pageSize)}>
                {t('Next schedules page')}
              </Button>
            </Stack>
          )}
        </Stack>
      </DialogContent>
      <DialogActions><Button onClick={onClose}>{t('Close')}</Button></DialogActions>
    </Dialog>
  )
}
