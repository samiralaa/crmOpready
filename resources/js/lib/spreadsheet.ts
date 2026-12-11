/**
 * Read the first sheet of an .xlsx file, or a .csv file, in the browser:
 * rows of text cells, header first. No library needed: an .xlsx file is a
 * zip of XML files, unzipped here with the browser's DecompressionStream.
 */

export type Sheet = string[][];

export async function readSpreadsheet(file: File): Promise<Sheet> {
    const name = file.name.toLowerCase();

    if (name.endsWith('.csv') || name.endsWith('.txt')) {
        return trim(parseCsv(await file.text()));
    }

    if (name.endsWith('.xlsx')) {
        return trim(await readXlsx(await file.arrayBuffer()));
    }

    throw new Error('unsupported');
}

/* CSV */

export function parseCsv(input: string): Sheet {
    const text = input.replace(/^﻿/, '');
    const firstLine = text.split(/\r?\n/, 1)[0] ?? '';
    const delimiter = [',', ';', '\t'].reduce((best, d) => (count(firstLine, d) > count(firstLine, best) ? d : best), ',');

    const rows: Sheet = [];
    let row: string[] = [];
    let cell = '';
    let quoted = false;

    for (let i = 0; i < text.length; i++) {
        const char = text[i];

        if (quoted) {
            if (char === '"' && text[i + 1] === '"') {
                cell += '"';
                i++;
            } else if (char === '"') {
                quoted = false;
            } else {
                cell += char;
            }
        } else if (char === '"') {
            quoted = true;
        } else if (char === delimiter) {
            row.push(cell);
            cell = '';
        } else if (char === '\n' || char === '\r') {
            if (char === '\r' && text[i + 1] === '\n') {
                i++;
            }
            row.push(cell);
            rows.push(row);
            row = [];
            cell = '';
        } else {
            cell += char;
        }
    }

    if (cell !== '' || row.length > 0) {
        row.push(cell);
        rows.push(row);
    }

    return rows;
}

function count(text: string, char: string): number {
    return text.split(char).length - 1;
}

/** A CSV that Excel opens with Arabic intact (UTF-8 with BOM). */
export function toCsv(rows: (string | number | null)[][]): Blob {
    const escape = (value: string | number | null): string => {
        const text = value === null ? '' : String(value);

        return /[",\n\r]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
    };

    return new Blob(['﻿' + rows.map((row) => row.map(escape).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
}

export function download(blob: Blob, fileName: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = fileName;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* XLSX */

interface ZipEntry {
    method: number;
    compressedSize: number;
    offset: number;
}

async function readXlsx(buffer: ArrayBuffer): Promise<Sheet> {
    const zip = unzipIndex(buffer);
    const read = async (path: string): Promise<string | null> => {
        const entry = zip.get(path);

        return entry ? new TextDecoder().decode(await inflate(buffer, entry)) : null;
    };

    const parse = (xml: string): Document => new DOMParser().parseFromString(xml, 'application/xml');

    // First sheet of the workbook (in tab order).
    let sheetPath = 'xl/worksheets/sheet1.xml';
    const workbook = await read('xl/workbook.xml');
    const rels = await read('xl/_rels/workbook.xml.rels');

    if (workbook && rels) {
        const firstSheet = parse(workbook).getElementsByTagName('sheet')[0];
        const relId = firstSheet?.getAttribute('r:id') ?? firstSheet?.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
        const target = Array.from(parse(rels).getElementsByTagName('Relationship')).find((r) => r.getAttribute('Id') === relId)?.getAttribute('Target');

        if (target) {
            sheetPath = target.startsWith('/') ? target.slice(1) : `xl/${target.replace(/^\.\//, '')}`;
        }
    }

    const shared: string[] = [];
    const sharedXml = await read('xl/sharedStrings.xml');

    if (sharedXml) {
        for (const si of Array.from(parse(sharedXml).getElementsByTagName('si'))) {
            shared.push(Array.from(si.getElementsByTagName('t')).map((t) => t.textContent ?? '').join(''));
        }
    }

    const dateStyles = await readDateStyles(read, parse);
    const sheetXml = await read(sheetPath);

    if (!sheetXml) {
        throw new Error('no-sheet');
    }

    const rows: Sheet = [];

    for (const rowEl of Array.from(parse(sheetXml).getElementsByTagName('row'))) {
        const rowIndex = Number(rowEl.getAttribute('r') ?? rows.length + 1) - 1;
        const row: string[] = [];

        for (const c of Array.from(rowEl.getElementsByTagName('c'))) {
            const ref = c.getAttribute('r') ?? '';
            const col = columnIndex(ref.replace(/\d+/g, '')) ?? row.length;
            const type = c.getAttribute('t');
            const raw = c.getElementsByTagName('v')[0]?.textContent ?? '';
            let value: string;

            if (type === 's') {
                value = shared[Number(raw)] ?? '';
            } else if (type === 'inlineStr') {
                value = Array.from(c.getElementsByTagName('t')).map((t) => t.textContent ?? '').join('');
            } else if (type === 'b') {
                value = raw === '1' ? 'true' : 'false';
            } else if (raw !== '' && dateStyles.has(Number(c.getAttribute('s') ?? -1))) {
                value = excelDate(Number(raw));
            } else {
                value = raw;
            }

            while (row.length < col) {
                row.push('');
            }
            row[col] = value;
        }

        while (rows.length < rowIndex) {
            rows.push([]);
        }
        rows[rowIndex] = row;
    }

    return rows;
}

/** Style indexes whose number format is a date. */
async function readDateStyles(read: (path: string) => Promise<string | null>, parse: (xml: string) => Document): Promise<Set<number>> {
    const xml = await read('xl/styles.xml');
    const result = new Set<number>();

    if (!xml) {
        return result;
    }

    const doc = parse(xml);
    const customDates = new Set<number>();

    for (const fmt of Array.from(doc.getElementsByTagName('numFmt'))) {
        const code = (fmt.getAttribute('formatCode') ?? '').replace(/"[^"]*"|\[[^\]]*\]/g, '').toLowerCase();

        if (/[dmy]/.test(code) && !/^[#0.,%\s]*$/.test(code)) {
            customDates.add(Number(fmt.getAttribute('numFmtId')));
        }
    }

    const xfs = doc.getElementsByTagName('cellXfs')[0];

    Array.from(xfs?.getElementsByTagName('xf') ?? []).forEach((xf, index) => {
        const id = Number(xf.getAttribute('numFmtId') ?? 0);

        if ((id >= 14 && id <= 22) || (id >= 45 && id <= 47) || customDates.has(id)) {
            result.add(index);
        }
    });

    return result;
}

function excelDate(serial: number): string {
    const date = new Date(Math.round((serial - 25569) * 86400 * 1000));
    const pad = (n: number): string => String(n).padStart(2, '0');
    const day = `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
    const hasTime = serial % 1 !== 0;

    return hasTime ? `${day} ${pad(date.getUTCHours())}:${pad(date.getUTCMinutes())}` : day;
}

function columnIndex(letters: string): number | null {
    if (!letters) {
        return null;
    }

    let index = 0;

    for (const char of letters.toUpperCase()) {
        index = index * 26 + (char.charCodeAt(0) - 64);
    }

    return index - 1;
}

/* ZIP */

function unzipIndex(buffer: ArrayBuffer): Map<string, ZipEntry> {
    const view = new DataView(buffer);
    let end = -1;

    for (let i = buffer.byteLength - 22; i >= Math.max(0, buffer.byteLength - 65557); i--) {
        if (view.getUint32(i, true) === 0x06054b50) {
            end = i;
            break;
        }
    }

    if (end < 0) {
        throw new Error('not-zip');
    }

    const entries = new Map<string, ZipEntry>();
    const total = view.getUint16(end + 10, true);
    let pointer = view.getUint32(end + 16, true);

    for (let n = 0; n < total; n++) {
        if (view.getUint32(pointer, true) !== 0x02014b50) {
            break;
        }

        const method = view.getUint16(pointer + 10, true);
        const compressedSize = view.getUint32(pointer + 20, true);
        const nameLength = view.getUint16(pointer + 28, true);
        const extraLength = view.getUint16(pointer + 30, true);
        const commentLength = view.getUint16(pointer + 32, true);
        const localOffset = view.getUint32(pointer + 42, true);
        const name = new TextDecoder().decode(new Uint8Array(buffer, pointer + 46, nameLength));

        const localName = view.getUint16(localOffset + 26, true);
        const localExtra = view.getUint16(localOffset + 28, true);

        entries.set(name, { method, compressedSize, offset: localOffset + 30 + localName + localExtra });
        pointer += 46 + nameLength + extraLength + commentLength;
    }

    return entries;
}

async function inflate(buffer: ArrayBuffer, entry: ZipEntry): Promise<Uint8Array> {
    const data = new Uint8Array(buffer, entry.offset, entry.compressedSize);

    if (entry.method === 0) {
        return data;
    }

    const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'));

    return new Uint8Array(await new Response(stream).arrayBuffer());
}

function trim(rows: Sheet): Sheet {
    const clean = rows.map((row) => (row ?? []).map((cell) => (cell ?? '').trim()));

    while (clean.length > 0 && clean[clean.length - 1]!.every((cell) => cell === '')) {
        clean.pop();
    }

    return clean.filter((row, index) => index === 0 || row.some((cell) => cell !== ''));
}
