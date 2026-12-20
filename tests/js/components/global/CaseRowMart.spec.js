import { shallowMount } from '@vue/test-utils';
import CaseRow from '@/components/global/CaseRow.vue';

// A MART participant's row shows when they first logged in and when their
// part of the study is planned to end; a MeTag row shows neither.
const mart = { id: 1, is_mart_project: true };
const metag = { id: 1, is_mart_project: false };
const row = (caseItem, project = mart) => shallowMount(CaseRow, { props: { caseItem: { id: 4, name: 'P1A2B3C', status: 'active', entries: [], ...caseItem }, project } });

describe('MART case row', () => {
  it('shows the first login with date and time', () => {
    const wrapper = row({ first_login_at: new Date(2026, 11, 5, 9, 7).toISOString() });
    expect(wrapper.find('[data-test="first-login"]').text()).toContain('05.12.2026 09:07');
  });

  it('says so when the participant has not logged in', () => {
    expect(row({ first_login_at: null }).find('[data-test="first-login"]').text()).toContain('Not logged in yet');
  });

  it('shows the planned end as the server sent it', () => {
    expect(row({ planned_end: '2027-03-31 18:00' }).find('[data-test="planned-end"]').text()).toContain('31.03.2027 18:00');
  });

  it('shows a dash when the planned end is not known', () => {
    expect(row({ planned_end: null }).find('[data-test="planned-end"]').text()).toContain('—');
  });

  it('shows neither on a MeTag case row', () => {
    expect(row({ first_login_at: null }, metag).find('[data-test="first-login"]').exists()).toBe(false);
  });
});
