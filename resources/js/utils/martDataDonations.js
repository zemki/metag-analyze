/**
 * Whether a MART project collects data donations. A saved choice wins;
 * without one it is on when the project has a data donation break or a
 * data donation questionnaire.
 *
 * @param {object} projectOptions  the MART entry's projectOptions
 * @param {Array<object>} schedules  the project's questionnaires
 * @return {boolean}
 */
export function collectsDataDonations(projectOptions = {}, schedules = []) {
  if (typeof projectOptions?.collectDataDonations === 'boolean') {
    return projectOptions.collectDataDonations;
  }
  const dataDonationBreak = projectOptions?.minBreakBetweenDataDonationQuestionnaires;
  if (dataDonationBreak !== undefined && dataDonationBreak !== null && dataDonationBreak !== '') {
    return true;
  }
  return schedules.some((schedule) => schedule.is_ios_data_donation || schedule.is_android_data_donation);
}
