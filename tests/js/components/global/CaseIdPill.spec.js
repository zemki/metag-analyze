import { shallowMount } from '@vue/test-utils';
import CaseRow from '@/components/global/CaseRow.vue';
import CaseDetailStrip from '@/components/global/CaseDetailStrip.vue';
import IDPill from '@/components/global/IDPill.vue';

// MART participants are known by their participant ID, so the row and the
// strip leave out the internal case number MeTag researchers see.
const caseItem = { id: 48, name: 'P1A2B3C', status: 'active', entries: [], user: { id: 9 } };
const mart = { id: 1, is_mart_project: true };
const metag = { id: 1, is_mart_project: false };

const idPill = (component, project) => shallowMount(component, { props: { caseItem, project } }).findComponent(IDPill);

describe('case ID pill', () => {
  it('shows the case number on a MeTag case row', () => {
    expect(idPill(CaseRow, metag).exists()).toBe(true);
  });

  it('leaves the case number out of a MART case row', () => {
    expect(idPill(CaseRow, mart).exists()).toBe(false);
  });

  it('shows the case number on a MeTag case strip', () => {
    expect(idPill(CaseDetailStrip, metag).exists()).toBe(true);
  });

  it('leaves the case number out of a MART case strip', () => {
    expect(idPill(CaseDetailStrip, mart).exists()).toBe(false);
  });
});
