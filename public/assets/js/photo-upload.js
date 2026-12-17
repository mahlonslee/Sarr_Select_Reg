/*
 * The photo upload form (templates/photos/upload.php).
 *
 * 1. HEIC photos. iPhones save photos as HEIC files, which this site's server
 *    cannot open (DECISIONS D45). When someone chooses HEIC files, this script
 *    converts them to JPEG here in the browser and puts the JPEGs in the file
 *    box in their place, so the form then sends ordinary JPEG files. JPEG, PNG
 *    and WebP files are left as they are.
 *
 *    The converter is the "heic-to" library in assets/vendor/heic-to/. It is
 *    large (3 MB), so it is only fetched when a HEIC file is chosen.
 *
 * 2. The date taken (D70, D74). A camera writes the date into the photo file.
 *    Converting a HEIC photo loses it, so it is read here first, from every
 *    chosen file. Each file is then listed under the file box with a date box
 *    of its own ("photo_dates[]", one per file in the same order), filled
 *    with the date found, for the uploader to keep, change or empty.
 *
 * 3. It warns straight away about too many or too large files; the server
 *    checks both again.
 *
 * Without JavaScript the form still sends JPEG, PNG and WebP photos, and the
 * server reads the date from a JPEG itself; a HEIC file is then refused by the
 * server with a message that says why.
 *
 * HTML it works with:
 *   <form data-photo-upload data-max-files="10" data-max-bytes="20971520">
 *       <input type="file" name="photos[]" multiple>
 *       <div data-photo-status hidden></div>
 *       <ul data-photo-dates hidden></ul>
 *       <button data-photo-submit>
 */
const CONVERTER = new URL('../vendor/heic-to/heic-to.js', import.meta.url);

/** How good the JPEG made from a HEIC photo is, 0 to 1. The server shrinks and re-saves it anyway. */
const JPEG_QUALITY = 0.92;

/** True when the file's name or type says it is a HEIC or HEIF photo. */
function looksLikeHeic(file) {
    return /\.(heic|heif)$/i.test(file.name) || /^image\/hei[cf]/i.test(file.type);
}

/** Convert one HEIC file to a JPEG file with the same name ending in .jpg. */
async function toJpeg(file) {
    const converter = await import(CONVERTER);
    const blob = await converter.heicTo({ blob: file, type: 'image/jpeg', quality: JPEG_QUALITY });
    const name = file.name.replace(/\.(heic|heif)$/i, '') + '.jpg';

    return new File([blob], name, { type: 'image/jpeg', lastModified: file.lastModified });
}

/*
 * Reading the date taken.
 *
 * In both JPEG and HEIC files the camera's data (EXIF) is a block that starts
 * with the letters "Exif", two zero bytes, and then a small TIFF structure:
 * a header, then lists ("IFDs") of numbered entries. The date is entry 0x9003
 * (DateTimeOriginal) of the Exif list, which entry 0x8769 of the first list
 * points to; entry 0x0132 (DateTime) of the first list is the fallback. A date
 * is 19 letters, "2026:05:12 14:03:55".
 */
const TAG_EXIF_LIST = 0x8769;
const TAG_DATE_ORIGINAL = 0x9003;
const TAG_DATE_TIME = 0x0132;

/** Where the next "Exif\0\0" starts in the bytes, from position `from` on; -1 when there is none. */
function findExif(bytes, from) {
    for (let at = bytes.indexOf(0x45, from); at !== -1; at = bytes.indexOf(0x45, at + 1)) {
        if (bytes[at + 1] === 0x78 && bytes[at + 2] === 0x69 && bytes[at + 3] === 0x66
            && bytes[at + 4] === 0 && bytes[at + 5] === 0) {
            return at;
        }
    }

    return -1;
}

/** The date in the TIFF structure `view` starts with, as 'YYYY-MM-DD', or '' when it holds none. */
function dateFromTiff(view) {
    const order = view.getUint16(0);
    if (order !== 0x4949 && order !== 0x4D4D) {
        return '';
    }
    const little = order === 0x4949;
    if (view.getUint16(2, little) !== 42) {
        return '';
    }

    /** The entries of the list at `offset`: tag number => where its value is written. */
    function entries(offset) {
        const found = new Map();
        const count = view.getUint16(offset, little);
        for (let i = 0; i < count; i += 1) {
            const entry = offset + 2 + i * 12;
            found.set(view.getUint16(entry, little), entry + 8);
        }

        return found;
    }

    /** The text of a date entry, which is too long for the entry itself and sits where the entry points. */
    function text(valueAt) {
        const start = view.getUint32(valueAt, little);
        let letters = '';
        for (let i = 0; i < 19; i += 1) {
            letters += String.fromCharCode(view.getUint8(start + i));
        }

        return letters;
    }

    const first = entries(view.getUint32(4, little));
    const candidates = [];
    if (first.has(TAG_EXIF_LIST)) {
        const exif = entries(view.getUint32(first.get(TAG_EXIF_LIST), little));
        if (exif.has(TAG_DATE_ORIGINAL)) {
            candidates.push(text(exif.get(TAG_DATE_ORIGINAL)));
        }
    }
    if (first.has(TAG_DATE_TIME)) {
        candidates.push(text(first.get(TAG_DATE_TIME)));
    }
    for (const candidate of candidates) {
        const parts = /^(\d{4}):(\d{2}):(\d{2})/.exec(candidate);
        if (parts !== null && Number(parts[1]) >= 1990 && Number(parts[2]) >= 1 && Number(parts[3]) >= 1) {
            return parts[1] + '-' + parts[2] + '-' + parts[3];
        }
    }

    return '';
}

/** The day a photo file says it was taken, 'YYYY-MM-DD', or '' when it does not say. */
async function dateTaken(file) {
    try {
        const bytes = new Uint8Array(await file.arrayBuffer());
        for (let at = findExif(bytes, 0); at !== -1; at = findExif(bytes, at + 1)) {
            try {
                const date = dateFromTiff(new DataView(bytes.buffer, at + 6));
                if (date !== '') {
                    return date;
                }
            } catch (error) {
                // Not a real EXIF block, only the same letters: look further on.
            }
        }
    } catch (error) {
        console.error(error);
    }

    return '';
}

export function setUp(form, readDate = dateTaken, convert = toJpeg) {
    const input = form.querySelector('input[type="file"]');
    const status = form.querySelector('[data-photo-status]');
    const dateList = form.querySelector('[data-photo-dates]');
    const submit = form.querySelector('[data-photo-submit]');
    const maxFiles = Number(form.dataset.maxFiles);
    const maxBytes = Number(form.dataset.maxBytes);

    function say(message, isError) {
        status.textContent = message;
        status.hidden = message === '';
        status.classList.toggle('is-error', Boolean(isError));
    }

    /** Hold the form back while files are being worked on, or when they cannot be sent. */
    function block(blocked) {
        submit.disabled = blocked;
    }

    /** List each file with a date box of its own, filled with the date found in it. */
    function showDates(entries) {
        dateList.textContent = '';
        entries.forEach(function ({ file, date }, index) {
            const box = document.createElement('input');
            box.type = 'text';
            box.name = 'photo_dates[]';
            box.value = date;
            box.id = 'field-photo-date-' + index;
            box.className = 'photo-dates__box';
            box.placeholder = 'YYYY-MM-DD';
            box.maxLength = 10;
            // A year, a year and month, or a full day; the server checks it again.
            box.pattern = '\\d{4}(-\\d{1,2}(-\\d{1,2})?)?';
            box.title = 'Write 2026, 2026-05 or 2026-05-12, or leave it empty.';

            const label = document.createElement('label');
            label.htmlFor = box.id;
            label.textContent = file.name + ', taken';

            const hint = document.createElement('span');
            hint.className = 'muted small';
            hint.textContent = date !== '' ? 'found in the photo' : 'no date found in the photo';

            const line = document.createElement('li');
            line.append(label, box, hint);
            dateList.appendChild(line);
        });
        dateList.hidden = entries.length === 0;
    }

    // Only the most recent selection may update the picker, its dates or the button.
    let selection = 0;
    async function prepare() {
        const mine = ++selection;
        const chosen = Array.from(input.files);
        say('', false);
        showDates([]);
        block(true);

        if (chosen.length > maxFiles) {
            say('At most ' + maxFiles + ' photos can be added at once. You chose ' + chosen.length + '.', true);
            return;
        }

        const entries = [];
        const problems = [];
        const tooLarge = ' is larger than ' + Math.round(maxBytes / 1048576) + ' MB.';
        for (const original of chosen) {
            if (original.size > maxBytes) {
                problems.push(original.name + tooLarge);
                continue;
            }
            // Read before conversion, which discards the camera date.
            const date = await readDate(original);
            if (mine !== selection) return;
            let file = original;
            if (looksLikeHeic(original)) {
                say('Converting ' + original.name + '…', false);
                try {
                    file = await convert(original);
                } catch (error) {
                    if (mine !== selection) return;
                    problems.push(original.name + ' could not be converted. Try saving it as a JPEG.');
                    continue;
                }
                if (mine !== selection) return;
            }
            if (file.size > maxBytes) {
                problems.push(original.name + ' after conversion' + tooLarge);
                continue;
            }
            entries.push({ file, date });
        }

        const ready = new DataTransfer();
        entries.forEach(entry => ready.items.add(entry.file));
        input.files = ready.files;
        showDates(entries);
        const summary = entries.length + (entries.length === 1 ? ' photo ready.' : ' photos ready.');
        say(problems.length ? summary + ' Skipped: ' + problems.join(' ') : '', problems.length > 0);
        block(entries.length === 0);
    }

    input.addEventListener('change', prepare);
    form.addEventListener('submit', function (event) {
        if (submit.disabled) event.preventDefault();
    });
    return prepare;
}

document.querySelectorAll('form[data-photo-upload]').forEach(form => setUp(form));
