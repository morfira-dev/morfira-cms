import { readApiError } from '../../api/http'

export const pageApprovalRequiredMessage = 'Get this revision approved before publishing or scheduling it.'

export class PageApprovalRequiredError extends Error {
  constructor() {
    super(pageApprovalRequiredMessage)
  }
}

export async function readPagePublicationError(response: Response): Promise<Error> {
  if (response.status === 409) {
    const body: unknown = await response.clone().json().catch(() => null)
    if (body && typeof body === 'object' && 'code' in body && body.code === 'page_approval_required') {
      return new PageApprovalRequiredError()
    }
  }

  return new Error(await readApiError(response))
}
