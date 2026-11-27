import { collectsDataDonations } from '@/utils/martDataDonations';

describe('collectsDataDonations', () => {
  it('keeps a saved on', () => {
    expect(collectsDataDonations({ collectDataDonations: true })).toBe(true);
  });

  it('keeps a saved off over a data donation questionnaire', () => {
    expect(collectsDataDonations({ collectDataDonations: false }, [{ is_ios_data_donation: true }])).toBe(false);
  });

  it('is on without a saved choice when a break is set', () => {
    expect(collectsDataDonations({ minBreakBetweenDataDonationQuestionnaires: 0 })).toBe(true);
  });

  it('is on without a saved choice when a questionnaire is a data donation', () => {
    expect(collectsDataDonations({}, [{ is_android_data_donation: true }])).toBe(true);
  });

  it('is off with no choice, break or data donation questionnaire', () => {
    expect(collectsDataDonations({}, [{ is_ios_data_donation: false }])).toBe(false);
  });
});
