import { trans } from '@/utils/trans';

/**
 * What each case status means, for the status pill's tooltip and the
 * status legend. MART projects speak of participants, not cases.
 */
export const caseStatusNotes = (mart = false) => (mart
  ? {
      pending: trans('Participant has not started yet'),
      active: trans('Participation in progress'),
      completed: trans('Participation has ended'),
      backend: trans('Backend-only case'),
    }
  : {
      pending: trans('Case not yet started by user'),
      active: trans('Case currently in progress'),
      completed: trans('Case has ended'),
      backend: trans('Backend-only case'),
    });
