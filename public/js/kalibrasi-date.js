/**
 * Shared Calibration Date Helpers
 * Calculates due dates without month-overflow or local timezone shift.
 */
(function (window) {
  window.addMonthsToIsoDate = function (isoDate, months) {
    if (!isoDate) return '';
    var parts = String(isoDate).trim().split('-').map(Number);
    if (parts.length !== 3 || parts.some(isNaN)) return '';

    var year = parts[0];
    var month = parts[1];
    var day = parts[2];
    var totalMonths = parseInt(months, 10);
    if (isNaN(totalMonths) || totalMonths < 1) {
      totalMonths = 12;
    }

    var zeroMonth = (month - 1) + totalMonths;
    var targetYear = year + Math.floor(zeroMonth / 12);
    var targetMonth = ((zeroMonth % 12) + 12) % 12;
    var lastDayOfTargetMonth = new Date(targetYear, targetMonth + 1, 0).getDate();
    var targetDay = Math.min(day, lastDayOfTargetMonth);

    return (
      targetYear +
      '-' +
      String(targetMonth + 1).padStart(2, '0') +
      '-' +
      String(targetDay).padStart(2, '0')
    );
  };
})(window);
