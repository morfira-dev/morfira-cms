import { useEffect, useId, useRef, useState } from 'react'
import {
  Alert, Button, Chip, CircularProgress, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, Stack, Table,
  TableBody, TableCell, TableContainer, TableHead, TableRow, TextField, Typography,
} from '../../ui'
import { useAdminLocale } from '../../i18n/AdminLocaleProvider'
import type { MessageKey } from '../../i18n/messages'
import { scheduleAbortableLoad } from '../../utils/scheduleAbortableLoad'
import type { PublicationSchedule } from '../publishing/api'
import { defaultLocalPublicationDateTime, toFuturePublicationTimestamp } from '../publishing/publicationDateTime'
import type { PublishedPage } from './api'
import {
  decidePageReview, getPageReviews, publishPageReview, PublishPageReviewError, schedulePageReview, type DecidePageReview, type PageReview,
} from './reviewsApi'

const statusLabels = {
  pending: 'In review',
  approved: 'Approved',
  changes_requested: 'Changes requested',
} as const satisfies Record<PageReview['status'], MessageKey>
const statuses = Object.keys(statusLabels) as PageReview['status'][]
const limit = 50
const commentLimit = 1000
const publicSiteUrl = import.meta.env.VITE_PUBLIC_SITE_URL || window.location.origin

interface PageReviewDialogProps {
  pageId?: string
  isOwner: boolean
  onClose: () => void
  onScheduled: (schedule: PublicationSchedule) => void
}

export function PageReviewDialog({ pageId, isOwner, onClose, onScheduled }: PageReviewDialogProps) {
  const { errorMessage, formatDateTime, t, locale } = useAdminLocale()
  const titleId = useId()
  const [status, setStatus] = useState<PageReview['status'] | ''>(pageId ? '' : 'pending')
  const [items, setItems] = useState<PageReview[]>([])
  const [loading, setLoading] = useState(true)
  const [reload, setReload] = useState(0)
  const [error, setError] = useState<string | null>(null)
  const [notice, setNotice] = useState<PageReview | null>(null)
  const [selected, setSelected] = useState<PageReview | null>(null)
  const [publishSelection, setPublishSelection] = useState<PageReview | null>(null)
  const [publication, setPublication] = useState<PublishedPage | null>(null)
  const [scheduleSelection, setScheduleSelection] = useState<{ review: PageReview; scheduledAt: string } | null>(null)
  const [scheduledPublication, setScheduledPublication] = useState<PublicationSchedule | null>(null)
  const [comment, setComment] = useState('')
  const [mutating, setMutating] = useState(false)
  const request = useRef<AbortController | null>(null)
  const actionPending = mutating || selected !== null || publishSelection !== null || scheduleSelection !== null

  useEffect(() => scheduleAbortableLoad((signal) => {
    getPageReviews({ status: status || undefined, pageId, limit }, signal)
      .then((results) => {
        if (signal.aborted) return
        setItems(results)
        setLoading(false)
      })
      .catch(() => {
        if (signal.aborted) return
        setItems([])
        setError(t('Could not load page reviews.'))
        setLoading(false)
      })
  }), [pageId, status, reload])

  useEffect(() => () => request.current?.abort(), [])

  function load(nextStatus = status) {
    setLoading(true)
    setError(null)
    setSelected(null)
    setPublishSelection(null)
    setPublication(null)
    setScheduleSelection(null)
    setScheduledPublication(null)
    setComment('')
    if (nextStatus === status) setReload((current) => current + 1)
    else setStatus(nextStatus)
  }

  async function decide(review: PageReview, decision: DecidePageReview) {
    if (!isOwner || review.status !== 'pending' || request.current) return
    const controller = new AbortController()
    request.current = controller
    setMutating(true)
    setError(null)
    setNotice(null)
    setPublication(null)
    setScheduledPublication(null)
    try {
      const updated = await decidePageReview(review.id, decision, controller.signal)
      if (controller.signal.aborted) return
      setItems((current) => current.flatMap((item) => {
        if (item.id !== updated.id) return [item]
        return !status || updated.status === status ? [updated] : []
      }))
      setSelected(null)
      setComment('')
      setNotice(updated)
    } catch (reason) {
      if (controller.signal.aborted) return
      setError(locale === 'en' && reason instanceof Error ? reason.message : t('Could not save the review decision.'))
    } finally {
      request.current = null
      if (!controller.signal.aborted) setMutating(false)
    }
  }

  function openChangesRequest(review: PageReview) {
    setSelected(review)
    setComment('')
    setError(null)
  }

  async function publish(review: PageReview) {
    if (!isOwner || review.status !== 'approved' || request.current) return
    const controller = new AbortController()
    request.current = controller
    setMutating(true)
    setError(null)
    setNotice(null)
    setPublication(null)
    setScheduledPublication(null)
    try {
      const published = await publishPageReview(review.id, controller.signal)
      if (controller.signal.aborted) return
      setPublication(published)
      setPublishSelection(null)
    } catch (reason) {
      if (controller.signal.aborted) return
      if (locale === 'en' && reason instanceof Error) setError(reason.message)
      else if (reason instanceof PublishPageReviewError && reason.status === 409) {
        setError(t('Publication conflicts with the current revision or public URL.'))
      } else setError(t('Could not publish the approved revision.'))
    } finally {
      request.current = null
      if (!controller.signal.aborted) setMutating(false)
    }
  }

  async function schedule(review: PageReview, scheduledAt: string) {
    if (!isOwner || review.status !== 'approved' || request.current) return
    const timestamp = toFuturePublicationTimestamp(scheduledAt)
    if (!timestamp) {
      setError(t('Choose a future publication date and time.'))
      return
    }

    const controller = new AbortController()
    request.current = controller
    setMutating(true)
    setError(null)
    setNotice(null)
    setPublication(null)
    setScheduledPublication(null)
    try {
      const saved = await schedulePageReview(review.id, timestamp, controller.signal)
      if (controller.signal.aborted) return
      setScheduledPublication(saved)
      setScheduleSelection(null)
      onScheduled(saved)
    } catch (reason) {
      if (controller.signal.aborted) return
      setError(errorMessage(reason, 'Could not schedule the approved revision.'))
    } finally {
      request.current = null
      if (!controller.signal.aborted) setMutating(false)
    }
  }

  return (
    <Dialog open fullWidth maxWidth="md" aria-labelledby={titleId} onClose={() => { if (!mutating) onClose() }}>
      <DialogTitle id={titleId}>{pageId ? t('Review history') : t('Review queue')}</DialogTitle>
      <DialogContent>
        <Stack spacing={2} sx={{ pt: 1 }}>
          <TextField
            select label={t('Review status')} value={status} disabled={mutating}
            onChange={(event) => load(event.target.value as PageReview['status'] | '')}
            sx={{ alignSelf: 'flex-start', minWidth: 180 }}
          >
            <MenuItem value="">{t('All statuses')}</MenuItem>
            {statuses.map((value) => <MenuItem key={value} value={value}>{t(statusLabels[value])}</MenuItem>)}
          </TextField>
          {error && <Alert severity="error">{error}</Alert>}
          {notice && <Alert severity="success">{t('Review decision saved for revision {{revision}}: {{status}}.', {
            revision: notice.revision, status: t(statusLabels[notice.status]),
          })}</Alert>}
          {publication && (
            <Alert severity="success">
              {t('Approved revision {{revision}} was published.', { revision: publication.sourceRevision })}{' '}
              <a href={`${publicSiteUrl}${publication.url}`} target="_blank" rel="noopener noreferrer">
                {t('Open the published page')}
              </a>
            </Alert>
          )}
          {scheduledPublication && (
            <Alert severity="success">
              {t('Approved revision {{revision}} is scheduled for {{date}}.', {
                revision: scheduledPublication.sourceVersion,
                date: formatDateTime(scheduledPublication.scheduledAt),
              })}
            </Alert>
          )}
          {loading ? <CircularProgress size={24} aria-label={t('Loading page reviews')} /> : items.length === 0 ? (
            !error && <Typography color="text.secondary">{t('No reviews match these filters.')}</Typography>
          ) : (
            <TableContainer>
              <Table size="small" aria-label={pageId ? t('Review history') : t('Review queue')}>
                <TableHead>
                  <TableRow>
                    <TableCell>{t('Draft page')}</TableCell>
                    <TableCell>{t('Draft revision')}</TableCell>
                    <TableCell>{t('Review status')}</TableCell>
                    <TableCell>{t('Submitted for review')}</TableCell>
                    <TableCell>{t('Review decision')}</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {items.map((review) => (
                    <TableRow key={review.id}>
                      <TableCell component="th" scope="row">
                        <Stack sx={{ alignItems: 'flex-start' }}>
                          <Typography variant="body2">{review.pageTitle}</Typography>
                          <Typography variant="caption" color="text.secondary">{review.locale} · {review.pageSlug}</Typography>
                          <Button
                            component="a"
                            href={`/_preview/page-reviews/${encodeURIComponent(review.id)}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            size="small"
                            sx={{ px: 0, textAlign: 'left' }}
                          >
                            {t('Preview submitted revision')}
                          </Button>
                        </Stack>
                      </TableCell>
                      <TableCell>{review.revision}</TableCell>
                      <TableCell><Chip size="small" label={t(statusLabels[review.status])} /></TableCell>
                      <TableCell>{formatDateTime(review.submittedAt)}</TableCell>
                      <TableCell>
                        {review.decidedAt && <Typography variant="body2">{formatDateTime(review.decidedAt)}</Typography>}
                        {review.comment && <Typography variant="body2" sx={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{review.comment}</Typography>}
                        {isOwner && review.status === 'pending' && (
                          <Stack direction="row" sx={{ gap: 1, flexWrap: 'wrap' }}>
                            <Button size="small" disabled={actionPending} onClick={() => void decide(review, { status: 'approved' })}>
                              {t('Approve review')}
                            </Button>
                            <Button size="small" disabled={actionPending} onClick={() => openChangesRequest(review)}>
                              {t('Request changes')}
                            </Button>
                          </Stack>
                        )}
                        {isOwner && review.status === 'approved' && (
                          <Stack direction="row" sx={{ gap: 1, flexWrap: 'wrap' }}>
                            <Button
                              size="small"
                              disabled={actionPending}
                              onClick={() => {
                                setError(null)
                                setPublishSelection(review)
                              }}
                            >
                              {t('Publish approved revision')}
                            </Button>
                            <Button
                              size="small"
                              disabled={actionPending}
                              onClick={() => {
                                setError(null)
                                setScheduleSelection({ review, scheduledAt: defaultLocalPublicationDateTime() })
                              }}
                            >
                              {t('Schedule approved revision')}
                            </Button>
                          </Stack>
                        )}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </TableContainer>
          )}
          {items.length === limit && <Typography variant="caption" color="text.secondary">{t('Showing the latest {{count}} reviews.', { count: limit })}</Typography>}
          {selected && (
            <Stack spacing={1} role="group" aria-label={t('Request changes')}>
              <Typography variant="subtitle2">{t('Revision {{revision}} · {{title}}', { revision: selected.revision, title: selected.pageTitle })}</Typography>
              <TextField
                label={t('Review decision comment')} value={comment} disabled={mutating}
                multiline minRows={2} onChange={(event) => setComment(event.target.value)}
                slotProps={{ htmlInput: { maxLength: commentLimit, 'aria-required': true } }}
              />
              <Stack direction="row" spacing={1}>
                <Button disabled={mutating} onClick={() => setSelected(null)}>{t('Cancel')}</Button>
                <Button
                  variant="contained"
                  disabled={mutating || !comment.trim() || comment.trim().length > commentLimit}
                  onClick={() => void decide(selected, { status: 'changes_requested', comment: comment.trim() })}
                >
                  {t('Confirm review decision')}
                </Button>
              </Stack>
            </Stack>
          )}
          {publishSelection && (
            <Stack spacing={1} role="group" aria-label={t('Confirm publication')}>
              <Typography variant="subtitle2">
                {t('Revision {{revision}} · {{title}}', { revision: publishSelection.revision, title: publishSelection.pageTitle })}
              </Typography>
              <Typography>{t('Publish this revision to the public site?')}</Typography>
              <Stack direction="row" spacing={1}>
                <Button autoFocus disabled={mutating} onClick={() => setPublishSelection(null)}>{t('Cancel')}</Button>
                <Button variant="contained" disabled={mutating} onClick={() => void publish(publishSelection)}>
                  {t('Confirm publish')}
                </Button>
              </Stack>
            </Stack>
          )}
          {scheduleSelection && (
            <Stack spacing={1} role="group" aria-label={t('Schedule approved revision publication')}>
              <Typography variant="subtitle2">
                {t('Revision {{revision}} · {{title}}', { revision: scheduleSelection.review.revision, title: scheduleSelection.review.pageTitle })}
              </Typography>
              <Typography>{t('This replaces any existing publication schedule for this page.')}</Typography>
              <TextField
                autoFocus
                type="datetime-local"
                label={t('Publish at')}
                value={scheduleSelection.scheduledAt}
                disabled={mutating}
                onChange={(event) => setScheduleSelection({ ...scheduleSelection, scheduledAt: event.target.value })}
                slotProps={{ inputLabel: { shrink: true } }}
              />
              <Stack direction="row" spacing={1}>
                <Button disabled={mutating} onClick={() => setScheduleSelection(null)}>{t('Cancel')}</Button>
                <Button
                  variant="contained"
                  disabled={mutating || !scheduleSelection.scheduledAt}
                  onClick={() => void schedule(scheduleSelection.review, scheduleSelection.scheduledAt)}
                >
                  {t('Confirm schedule')}
                </Button>
              </Stack>
            </Stack>
          )}
        </Stack>
      </DialogContent>
      <DialogActions>
        <Button disabled={loading || mutating} onClick={() => load()}>{t('Reload reviews')}</Button>
        <Button disabled={mutating} onClick={onClose}>{t('Close')}</Button>
      </DialogActions>
    </Dialog>
  )
}
