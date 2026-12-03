import { shallowMount } from '@vue/test-utils';
import ProjectCasesView from '@/components/ProjectCasesView.vue';

// The server refuses the treemap for MART projects, so the menu must not offer
// it. A project's questions can come before the MART marker in `inputs`.
describe('ProjectCasesView actions menu', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const menuLink = async (projectInputs, path) => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
    });
    await wrapper.setData({ actionsDropdownOpen: true });

    return wrapper.find(`a[href$="${path}"]`);
  };
  const treemapLink = (projectInputs) => menuLink(projectInputs, '/treemap');

  it('offers the Notification Center on a MeTag project', async () => {
    const link = await menuLink(JSON.stringify([{ name: 'Mood', type: 'text' }]), '/notifications');

    expect(link.exists()).toBe(true);
  });

  it('hides the Notification Center on a MART project', async () => {
    const link = await menuLink(JSON.stringify([{ type: 'mart' }]), '/notifications');

    expect(link.exists()).toBe(false);
  });

  it('hides the actions menu on a MART project', () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
    });

    expect(wrapper.find('[data-test="actions-menu"]').exists()).toBe(false);
  });

  it('offers the treemap on a MeTag project', async () => {
    const link = await treemapLink(JSON.stringify([{ name: 'Mood', type: 'text' }]));

    expect(link.exists()).toBe(true);
  });

  it('hides the treemap on a MART project', async () => {
    const link = await treemapLink(JSON.stringify([{ type: 'mart' }]));

    expect(link.exists()).toBe(false);
  });

  it('hides the treemap wherever the MART marker sits', async () => {
    const link = await treemapLink(JSON.stringify([{ name: 'Mood', type: 'text' }, { type: 'mart' }]));

    expect(link.exists()).toBe(false);
  });
});

// MART questions live in the MART database, so the project page offers their
// list, with the values the answers are stored as. MeTag keeps its own views.
describe('ProjectCasesView MART questions', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const questionsButton = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
  }).find('[data-test="mart-questions"]');

  it('offers the questions on a MART project', () => {
    expect(questionsButton(JSON.stringify([{ type: 'mart' }])).exists()).toBe(true);
  });

  it('offers no MART questions on a MeTag project', () => {
    expect(questionsButton(JSON.stringify([{ name: 'Mood', type: 'text' }])).exists()).toBe(false);
  });

  it('opens the list from the button', async () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
    });

    await wrapper.find('[data-test="mart-questions"]').trigger('click');

    expect(wrapper.findComponent({ name: 'MartQuestionsModal' }).exists()).toBe(true);
  });
});

// The case rows and the case strip take their MeTag-only actions (QR code login,
// close early) from these capabilities. MART participants sign in with email and
// password, so a MART project offers no QR code.
describe('ProjectCasesView capabilities', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const capabilities = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
  }).vm.capabilities;

  it('offers the QR code on a MeTag project', () => {
    expect(capabilities(JSON.stringify([{ name: 'Mood', type: 'text' }])).showQRAction).toBe(true);
  });

  it('offers no QR code on a MART project', () => {
    expect(capabilities(JSON.stringify([{ type: 'mart' }])).showQRAction).toBe(false);
  });

  it('offers no early close on a MART project', () => {
    expect(capabilities(JSON.stringify([{ type: 'mart' }])).showCloseEarlyAction).toBe(false);
  });

  it('marks the project it gives the case rows as MART', () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
    });

    expect(wrapper.vm.localProject.is_mart_project).toBe(true);
  });
});

// Participants type the project ID into the MART app to log in.
describe('ProjectCasesView project ID', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const projectId = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 42, name: 'Study', description: 'A study' }, projectInputs },
  }).find('[data-test="project-id"]');

  it('shows the project ID on a MART project', () => {
    expect(projectId(JSON.stringify([{ type: 'mart' }])).text()).toBe('42');
  });

  it('shows no project ID on a MeTag project', () => {
    expect(projectId(JSON.stringify([{ name: 'Mood', type: 'text' }])).exists()).toBe(false);
  });
});

describe('ProjectCasesView header', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const mountView = () => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
  });

  it('shows the download of all data without opening the actions menu', () => {
    expect(mountView().find('[data-test="download-all-data"]').exists()).toBe(true);
  });

  it('opens the questionnaires with the one asked for in the items list', async () => {
    const wrapper = mountView();
    await wrapper.setData({ showMartQuestions: true });
    wrapper.findComponent({ name: 'MartQuestionsModal' }).vm.$emit('edit', 3);
    await wrapper.vm.$nextTick();

    expect([wrapper.vm.showQuestionnaires, wrapper.vm.openQuestionnaireId]).toEqual([true, 3]);
  });

  it('closes the items list when a questionnaire opens', async () => {
    const wrapper = mountView();
    await wrapper.setData({ showMartQuestions: true });
    wrapper.findComponent({ name: 'MartQuestionsModal' }).vm.$emit('edit', 3);
    await wrapper.vm.$nextTick();

    expect(wrapper.vm.showMartQuestions).toBe(false);
  });

  it('opens the questionnaires button without a questionnaire', async () => {
    const wrapper = mountView();
    await wrapper.setData({ openQuestionnaireId: 3 });
    await wrapper.find('[data-test="mart-questionnaires"]').trigger('click');

    expect([wrapper.vm.showQuestionnaires, wrapper.vm.openQuestionnaireId]).toEqual([true, null]);
  });
});

describe('ProjectCasesView questionnaires', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
    window.history.replaceState(null, '', '/');
  });

  const mountView = (projectInputs = JSON.stringify([{ type: 'mart' }])) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs },
    // The overlay renders, so the stubbed manager inside it can be found.
    global: { stubs: { OverlayPanel: false } },
  });
  const manager = (wrapper) => wrapper.findComponent({ name: 'MartQuestionnaireManager' });

  it('offers no questionnaires button on a MeTag project', () => {
    expect(mountView(JSON.stringify([{ name: 'Mood', type: 'text' }])).find('[data-test="mart-questionnaires"]').exists()).toBe(false);
  });

  it('shows the questionnaire manager once the button is clicked', async () => {
    const wrapper = mountView();
    await wrapper.find('[data-test="mart-questionnaires"]').trigger('click');

    expect(manager(wrapper).exists()).toBe(true);
  });

  it('opens the questionnaires for a project just created', () => {
    window.history.replaceState(null, '', '/projects/1?questionnaires=1');

    expect(mountView().vm.showQuestionnaires).toBe(true);
  });

  it('drops the questionnaires flag from the address once used', () => {
    window.history.replaceState(null, '', '/projects/1?questionnaires=1');
    mountView();

    expect(window.location.search).toBe('');
  });

  it('passes a saved data donation setting to the manager', async () => {
    const wrapper = mountView(JSON.stringify([{ type: 'mart', projectOptions: { collectDataDonations: true } }]));
    await wrapper.find('[data-test="mart-questionnaires"]').trigger('click');

    expect(manager(wrapper).props('collectDataDonations')).toBe(true);
  });

  it('turns data donations on for a project with a data donation questionnaire', async () => {
    const wrapper = mountView();
    await wrapper.find('[data-test="mart-questionnaires"]').trigger('click');
    manager(wrapper).vm.$emit('loaded', [{ id: 1, is_ios_data_donation: true }]);
    await wrapper.vm.$nextTick();

    expect(manager(wrapper).props('collectDataDonations')).toBe(true);
  });
});

describe('ProjectCasesView row status', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const viewFor = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
  });

  it("uses the server's status for a MART case without a last day", () => {
    const wrapper = viewFor(JSON.stringify([{ type: 'mart' }]));

    expect(wrapper.vm.calculateStatusFromDate({ status: 'active', last_day: 'Case not started by the user' })).toBe('active');
  });

  it('keeps a MeTag case without a last day pending', () => {
    const wrapper = viewFor(JSON.stringify([{ name: 'Mood', type: 'text' }]));

    expect(wrapper.vm.calculateStatusFromDate({ status: 'active', last_day: 'Case not started by the user' })).toBe('pending');
  });
});
