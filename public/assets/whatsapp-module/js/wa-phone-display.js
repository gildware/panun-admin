(function (window) {
  "use strict";

  var DIAL_ISO = {
    '211': 'ss',
    '212': 'ma',
    '213': 'dz',
    '216': 'tn',
    '218': 'ly',
    '220': 'gm',
    '221': 'sn',
    '222': 'mr',
    '223': 'ml',
    '224': 'gn',
    '225': 'ci',
    '226': 'bf',
    '227': 'ne',
    '228': 'tg',
    '229': 'bj',
    '230': 'mu',
    '231': 'lr',
    '232': 'sl',
    '233': 'gh',
    '234': 'ng',
    '235': 'td',
    '236': 'cf',
    '237': 'cm',
    '238': 'cv',
    '239': 'st',
    '240': 'gq',
    '241': 'ga',
    '242': 'cg',
    '243': 'cd',
    '244': 'ao',
    '245': 'gw',
    '246': 'io',
    '247': 'ac',
    '248': 'sc',
    '249': 'sd',
    '250': 'rw',
    '251': 'et',
    '252': 'so',
    '253': 'dj',
    '254': 'ke',
    '255': 'tz',
    '256': 'ug',
    '257': 'bi',
    '258': 'mz',
    '260': 'zm',
    '261': 'mg',
    '262': 're',
    '263': 'zw',
    '264': 'na',
    '265': 'mw',
    '266': 'ls',
    '267': 'bw',
    '268': 'sz',
    '269': 'km',
    '290': 'sh',
    '291': 'er',
    '297': 'aw',
    '298': 'fo',
    '299': 'gl',
    '350': 'gi',
    '351': 'pt',
    '352': 'lu',
    '353': 'ie',
    '354': 'is',
    '355': 'al',
    '356': 'mt',
    '357': 'cy',
    '358': 'fi',
    '359': 'bg',
    '370': 'lt',
    '371': 'lv',
    '372': 'ee',
    '373': 'md',
    '374': 'am',
    '375': 'by',
    '376': 'ad',
    '377': 'mc',
    '378': 'sm',
    '380': 'ua',
    '381': 'rs',
    '382': 'me',
    '383': 'xk',
    '385': 'hr',
    '386': 'si',
    '387': 'ba',
    '389': 'mk',
    '420': 'cz',
    '421': 'sk',
    '423': 'li',
    '500': 'fk',
    '501': 'bz',
    '502': 'gt',
    '503': 'sv',
    '504': 'hn',
    '505': 'ni',
    '506': 'cr',
    '507': 'pa',
    '508': 'pm',
    '509': 'ht',
    '590': 'gp',
    '591': 'bo',
    '592': 'gy',
    '593': 'ec',
    '594': 'gf',
    '595': 'py',
    '596': 'mq',
    '597': 'sr',
    '598': 'uy',
    '599': 'cw',
    '670': 'tl',
    '672': 'nf',
    '673': 'bn',
    '674': 'nr',
    '675': 'pg',
    '676': 'to',
    '677': 'sb',
    '678': 'vu',
    '679': 'fj',
    '680': 'pw',
    '681': 'wf',
    '682': 'ck',
    '683': 'nu',
    '685': 'ws',
    '686': 'ki',
    '687': 'nc',
    '688': 'tv',
    '689': 'pf',
    '690': 'tk',
    '691': 'fm',
    '692': 'mh',
    '850': 'kp',
    '852': 'hk',
    '853': 'mo',
    '855': 'kh',
    '856': 'la',
    '880': 'bd',
    '886': 'tw',
    '960': 'mv',
    '961': 'lb',
    '962': 'jo',
    '963': 'sy',
    '964': 'iq',
    '965': 'kw',
    '966': 'sa',
    '967': 'ye',
    '968': 'om',
    '970': 'ps',
    '971': 'ae',
    '972': 'il',
    '973': 'bh',
    '974': 'qa',
    '975': 'bt',
    '976': 'mn',
    '977': 'np',
    '992': 'tj',
    '993': 'tm',
    '994': 'az',
    '995': 'ge',
    '996': 'kg',
    '998': 'uz',
    '20': 'eg',
    '27': 'za',
    '30': 'gr',
    '31': 'nl',
    '32': 'be',
    '33': 'fr',
    '34': 'es',
    '36': 'hu',
    '39': 'it',
    '40': 'ro',
    '41': 'ch',
    '43': 'at',
    '44': 'gb',
    '45': 'dk',
    '46': 'se',
    '47': 'no',
    '48': 'pl',
    '49': 'de',
    '51': 'pe',
    '52': 'mx',
    '53': 'cu',
    '54': 'ar',
    '55': 'br',
    '56': 'cl',
    '57': 'co',
    '58': 've',
    '60': 'my',
    '61': 'au',
    '62': 'id',
    '63': 'ph',
    '64': 'nz',
    '65': 'sg',
    '66': 'th',
    '81': 'jp',
    '82': 'kr',
    '84': 'vn',
    '86': 'cn',
    '90': 'tr',
    '91': 'in',
    '92': 'pk',
    '93': 'af',
    '94': 'lk',
    '95': 'mm',
    '98': 'ir',
    '1': 'us',
    '7': 'ru'
  };

  var DIALS = Object.keys(DIAL_ISO).sort(function (a, b) {
    return b.length - a.length || a.localeCompare(b);
  });

  function raw(phone) {
    return String(phone || "").trim();
  }

  function isSocialId(phone) {
    var value = raw(phone);
    return value.indexOf("FB_") === 0 || value.indexOf("IG_") === 0;
  }

  function digits(phone) {
    var value = raw(phone);
    if (!value) return "";
    if (isSocialId(value)) {
      return value.slice(3).replace(/\D+/g, "");
    }
    var out = value.replace(/\D+/g, "");
    if (out.indexOf("00") === 0) out = out.slice(2);
    return out;
  }

  function indianNational(phone) {
    if (isSocialId(phone)) return null;
    var value = digits(phone);
    if (!value) return null;
    if (value.length === 12 && value.indexOf("91") === 0) value = value.slice(2);
    else if (value.length === 11 && value.charAt(0) === "0") value = value.slice(1);
    if (value.length === 10 && /^[6-9]\d{9}$/.test(value)) return value;
    return null;
  }

  function countryIso(phone) {
    if (isSocialId(phone)) return null;
    if (indianNational(phone)) return "in";
    var value = digits(phone);
    if (!value || value.length <= 10) return null;
    for (var i = 0; i < DIALS.length; i++) {
      var dial = DIALS[i];
      if (value.indexOf(dial) === 0 && value.length > dial.length) {
        return DIAL_ISO[dial];
      }
    }
    return null;
  }

  function groupNational(national) {
    var len = national.length;
    if (len === 9) return national.slice(0, 2) + " " + national.slice(2, 5) + " " + national.slice(5);
    if (len === 10) return national.slice(0, 3) + " " + national.slice(3, 6) + " " + national.slice(6);
    if (len === 8) return national.slice(0, 4) + " " + national.slice(4);
    return national;
  }

  function format(phone) {
    var value = raw(phone);
    if (!value) return "—";
    if (isSocialId(value)) {
      var social = digits(value);
      return social || "—";
    }
    var indian = indianNational(value);
    if (indian) return indian;
    var d = digits(value);
    if (!d) return "—";
    if (d.length <= 10) return d;
    var iso = countryIso(value);
    var dial = null;
    if (iso) {
      for (var i = 0; i < DIALS.length; i++) {
        if (DIAL_ISO[DIALS[i]] === iso && d.indexOf(DIALS[i]) === 0) {
          dial = DIALS[i];
          break;
        }
      }
    }
    if (!dial) return "+" + d;
    return "+" + dial + " " + groupNational(d.slice(dial.length));
  }

  function escapeHtml(value) {
    return String(value || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function flagHtml(phone) {
    var iso = countryIso(phone);
    if (!iso) return "";
    return '<span class="wa-phone-flag iti__flag iti__' + iso + '" aria-hidden="true" title="' + iso.toUpperCase() + '"></span>';
  }

  function html(phone, text) {
    var label = text != null && String(text).trim() !== "" ? String(text) : format(phone);
    return flagHtml(phone) + '<span class="wa-phone-label">' + escapeHtml(label) + "</span>";
  }

  function setLine(el, phone, text) {
    if (!el) return;
    el.innerHTML = html(phone, text);
  }

  function chatTitleHtml(phone, displayLine) {
    var number = format(phone);
    var line = String(displayLine || "").trim();
    var name = "";
    var suffix = " (" + number + ")";
    if (line && line !== number) {
      name = line.slice(-suffix.length) === suffix ? line.slice(0, -suffix.length) : line;
    }
    var out = flagHtml(phone);
    if (name) {
      out += '<span class="wa-phone-name">' + escapeHtml(name) + '</span>';
      out += '<span class="wa-phone-number">(' + escapeHtml(number) + ")</span>";
    } else {
      out += '<span class="wa-phone-number">' + escapeHtml(number) + "</span>";
    }
    return out;
  }

  function setChatTitle(el, phone, displayLine) {
    if (!el) return;
    el.innerHTML = chatTitleHtml(phone, displayLine);
  }

  window.WaPhoneDisplay = {
    digits: digits,
    format: format,
    countryIso: countryIso,
    flagHtml: flagHtml,
    html: html,
    setLine: setLine,
    chatTitleHtml: chatTitleHtml,
    setChatTitle: setChatTitle,
    isIndian: function (phone) { return !!indianNational(phone); }
  };
})(window);
