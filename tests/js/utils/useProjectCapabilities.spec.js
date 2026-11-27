import { ref } from 'vue';
import { useProjectCapabilities } from '@/utils/useProjectCapabilities';

// CaseRow, CaseDetailStrip and EntryTable pass the project as a getter,
// `() => props.project`, so the composable must read getters too.
describe('useProjectCapabilities', () => {
  it('reads a MART project passed as a getter', () => {
    expect(useProjectCapabilities(() => ({ is_mart_project: true })).value.showQRAction).toBe(false);
  });

  it('reads a MART project passed as a ref', () => {
    expect(useProjectCapabilities(ref({ is_mart_project: true })).value.showQRAction).toBe(false);
  });

  it('reads a MART project passed as a plain object', () => {
    expect(useProjectCapabilities({ is_mart_project: true }).value.showQRAction).toBe(false);
  });

  it('keeps the QR code for a MeTag project passed as a getter', () => {
    expect(useProjectCapabilities(() => ({ is_mart_project: false })).value.showQRAction).toBe(true);
  });
});

describe('useProjectCapabilities case rows', () => {
  const mart = () => useProjectCapabilities({ is_mart_project: true }).value;

  it('opens an active MART case', () => {
    expect(mart().isCaseClickable('active')).toBe(true);
  });

  it('opens a completed MART case', () => {
    expect(mart().isCaseClickable('completed')).toBe(true);
  });

  it('keeps a pending MART case closed', () => {
    expect(mart().isCaseClickable('pending')).toBe(false);
  });

  it('explains a pending MART case', () => {
    expect(mart().caseClickDisabledReason('pending')).toBe('Mobile-app cases can be inspected once the participant has logged in to the app.');
  });

  it('gives no reason for an active MART case', () => {
    expect(mart().caseClickDisabledReason('active')).toBe(null);
  });
});
