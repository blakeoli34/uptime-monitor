const config = require('./config');

const formatters = new Map();

function formatterFor(timeZone) {
    if (!formatters.has(timeZone)) {
        // en-CA formats dates as YYYY-MM-DD.
        formatters.set(timeZone, new Intl.DateTimeFormat('en-CA', {
            timeZone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit'
        }));
    }
    return formatters.get(timeZone);
}

/** Calendar date (YYYY-MM-DD) of `date` in the app timezone. */
function localDate(date = new Date(), timeZone = config.app.timezone) {
    return formatterFor(timeZone).format(date);
}

module.exports = { localDate };
