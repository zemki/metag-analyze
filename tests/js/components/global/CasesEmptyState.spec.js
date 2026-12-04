import { shallowMount } from '@vue/test-utils';
import CasesEmptyState from '@/components/global/CasesEmptyState.vue';

// MART participants join from the app, so a MART project has no case to create.
describe('CasesEmptyState', () => {
  it('tells a MART researcher that participants join from the app', () => {
    const wrapper = shallowMount(CasesEmptyState, { props: { mart: true } });

    expect(wrapper.text()).toContain('Participants appear here once they log in to the MART app with the project ID and password.');
  });

  it('offers no case creation without a create URL', () => {
    const wrapper = shallowMount(CasesEmptyState, { props: { mart: true } });

    expect(wrapper.find('a').exists()).toBe(false);
  });

  it('offers case creation with a create URL', () => {
    const wrapper = shallowMount(CasesEmptyState, { props: { createUrl: '/projects/1/cases/new' } });

    expect(wrapper.find('a').attributes('href')).toBe('/projects/1/cases/new');
  });
});
