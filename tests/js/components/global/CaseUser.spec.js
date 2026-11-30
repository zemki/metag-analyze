import { shallowMount } from '@vue/test-utils';
import CaseRow from '@/components/global/CaseRow.vue';
import CaseDetailStrip from '@/components/global/CaseDetailStrip.vue';

// MART participants are known by their participant ID only, so the row and
// the strip leave out the user line that shows a MeTag participant's email.
const caseItem = { id: 4, name: 'P1A2B3C', status: 'active', entries: [], user: { id: 9, email: 'someone@example.org' } };
const mart = { id: 1, is_mart_project: true };
const metag = { id: 1, is_mart_project: false };

const userLine = (component, project) => shallowMount(component, { props: { caseItem, project } }).find('[data-test="case-user"]');

describe('case user line', () => {
  it('shows the email on a MeTag case row', () => {
    expect(userLine(CaseRow, metag).text()).toContain('someone@example.org');
  });

  it('leaves the user out of a MART case row', () => {
    expect(userLine(CaseRow, mart).exists()).toBe(false);
  });

  it('shows the email on a MeTag case strip', () => {
    expect(userLine(CaseDetailStrip, metag).text()).toContain('someone@example.org');
  });

  it('leaves the user out of a MART case strip', () => {
    expect(userLine(CaseDetailStrip, mart).exists()).toBe(false);
  });
});
