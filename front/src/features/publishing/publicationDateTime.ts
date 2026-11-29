export function defaultLocalPublicationDateTime(): string {
  return toLocalPublicationDateTime(new Date(Date.now() + 60 * 60 * 1000).toISOString())
}

export function toLocalPublicationDateTime(value: string): string {
  const date = new Date(value)
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
  return local.toISOString().slice(0, 16)
}

export function toFuturePublicationTimestamp(value: string): string | null {
  const date = new Date(value)
  return date > new Date() ? date.toISOString() : null
}
