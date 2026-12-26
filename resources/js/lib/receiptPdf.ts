export interface ReceiptPdfInput {
    schoolName: string;
    badgeLabel?: string | null;
    planLabel: string;
    accessLabel: string;
    amountLabel: string;
    provider: string;
    invoiceNumber?: string | null;
    reference: string;
    paidAtLabel: string;
    customerName?: string | null;
    receiptEmail?: string | null;
    courseName?: string | null;
}

const PAGE_WIDTH = 1275; // 8.5in * 150dpi
const PAGE_HEIGHT = 1650; // 11in * 150dpi

const SANS_FONT =
    '-apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
const MONO_FONT =
    'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';

function roundRect(
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    w: number,
    h: number,
    r: number,
): void {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
}

export function renderReceiptCanvas(input: ReceiptPdfInput): HTMLCanvasElement {
    const canvas = document.createElement('canvas');
    canvas.width = PAGE_WIDTH;
    canvas.height = PAGE_HEIGHT;

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return canvas;
    }

    // Crisp white page background
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, PAGE_WIDTH, PAGE_HEIGHT);

    // Subtle outer decorative top accent bar
    const grad = ctx.createLinearGradient(0, 0, PAGE_WIDTH, 0);
    grad.addColorStop(0, '#d97757');
    grad.addColorStop(0.5, '#e28868');
    grad.addColorStop(1, '#10b981');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, PAGE_WIDTH, 12);

    const cardX = 88;
    const cardY = 88;
    const cardW = PAGE_WIDTH - cardX * 2;
    const cardH = PAGE_HEIGHT - cardY * 2;
    const padX = 76;
    const innerX = cardX + padX;
    const innerW = cardW - padX * 2;

    // Main receipt card surface with hairline border
    roundRect(ctx, cardX, cardY, cardW, cardH, 32);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.strokeStyle = '#e4e4e7';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Header band
    let y = cardY + 78;

    // Brand mark pill
    roundRect(ctx, innerX, y - 6, 44, 44, 14);
    ctx.fillStyle = '#18181b';
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.font = `700 22px ${SANS_FONT}`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('L', innerX + 22, y + 17);

    // School name eyebrow
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#71717a';
    ctx.font = `600 18px ${SANS_FONT}`;
    ctx.fillText(
        (input.schoolName || 'LSI Engine').toUpperCase(),
        innerX + 60,
        y + 23,
    );

    // PAID status badge on right
    const badgeW = 148;
    const badgeH = 48;
    const badgeX = innerX + innerW - badgeW;
    const badgeY = y - 6;
    roundRect(ctx, badgeX, badgeY, badgeW, badgeH, 24);
    ctx.fillStyle = '#ecfdf5';
    ctx.fill();
    ctx.strokeStyle = '#a7f3d0';
    ctx.lineWidth = 2;
    ctx.stroke();

    ctx.fillStyle = '#047857';
    ctx.font = `700 20px ${SANS_FONT}`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('✓  PAID', badgeX + badgeW / 2, badgeY + badgeH / 2 + 1);

    // Title + Invoice number
    y += 96;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#09090b';
    ctx.font = `700 44px ${SANS_FONT}`;
    ctx.fillText('Payment Receipt', innerX, y);

    if (input.invoiceNumber) {
        y += 38;
        ctx.fillStyle = '#71717a';
        ctx.font = `500 22px ${MONO_FONT}`;
        ctx.fillText(input.invoiceNumber, innerX, y);
    }

    // Subtle right-aligned issue date under badge
    if (input.paidAtLabel) {
        ctx.textAlign = 'right';
        ctx.fillStyle = '#71717a';
        ctx.font = `500 18px ${SANS_FONT}`;
        ctx.fillText('Issued', innerX + innerW, cardY + 150);
        ctx.fillStyle = '#18181b';
        ctx.font = `600 20px ${SANS_FONT}`;
        ctx.fillText(input.paidAtLabel, innerX + innerW, cardY + 178);
    }

    // Hairline divider
    y += 42;
    ctx.strokeStyle = '#f4f4f5';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(innerX, y);
    ctx.lineTo(innerX + innerW, y);
    ctx.stroke();

    // Hero amount panel
    y += 38;
    const heroH = 196;
    roundRect(ctx, innerX, y, innerW, heroH, 24);
    ctx.fillStyle = '#fafafa';
    ctx.fill();
    ctx.strokeStyle = '#e4e4e7';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.textAlign = 'center';
    ctx.fillStyle = '#71717a';
    ctx.font = `600 18px ${SANS_FONT}`;
    ctx.fillText('AMOUNT PAID', PAGE_WIDTH / 2, y + 52);

    ctx.fillStyle = '#09090b';
    ctx.font = `700 66px ${SANS_FONT}`;
    ctx.fillText(input.amountLabel, PAGE_WIDTH / 2, y + 122);

    ctx.fillStyle = '#52525b';
    ctx.font = `500 20px ${SANS_FONT}`;
    ctx.fillText(
        `${input.planLabel}  ·  ${input.provider}`,
        PAGE_WIDTH / 2,
        y + 162,
    );

    // Itemized summary table
    y += heroH + 54;
    ctx.textAlign = 'left';
    ctx.fillStyle = '#71717a';
    ctx.font = `700 16px ${SANS_FONT}`;
    ctx.fillText('SUMMARY', innerX, y);

    y += 22;
    const summaryH = 210;
    roundRect(ctx, innerX, y, innerW, summaryH, 20);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.strokeStyle = '#e4e4e7';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    // Table header row
    ctx.fillStyle = '#f4f4f5';
    roundRect(ctx, innerX + 1, y + 1, innerW - 2, 52, 19);
    ctx.fill();
    ctx.fillRect(innerX + 1, y + 32, innerW - 2, 21);

    ctx.fillStyle = '#71717a';
    ctx.font = `600 15px ${SANS_FONT}`;
    ctx.textAlign = 'left';
    ctx.fillText('DESCRIPTION', innerX + 28, y + 33);
    ctx.textAlign = 'center';
    ctx.fillText('QTY', innerX + innerW - 210, y + 33);
    ctx.textAlign = 'right';
    ctx.fillText('AMOUNT', innerX + innerW - 28, y + 33);

    // Line item row
    ctx.textAlign = 'left';
    ctx.fillStyle = '#09090b';
    ctx.font = `600 22px ${SANS_FONT}`;
    ctx.fillText(input.planLabel, innerX + 28, y + 98);

    const subDesc = input.courseName
        ? `${input.accessLabel} — ${input.courseName}`
        : input.accessLabel;
    ctx.fillStyle = '#71717a';
    ctx.font = `400 17px ${SANS_FONT}`;
    ctx.fillText(subDesc, innerX + 28, y + 126);

    ctx.textAlign = 'center';
    ctx.fillStyle = '#18181b';
    ctx.font = `500 21px ${SANS_FONT}`;
    ctx.fillText('1', innerX + innerW - 210, y + 108);

    ctx.textAlign = 'right';
    ctx.fillStyle = '#09090b';
    ctx.font = `600 22px ${SANS_FONT}`;
    ctx.fillText(input.amountLabel, innerX + innerW - 28, y + 108);

    // Total divider & row
    const totalY = y + 148;
    ctx.strokeStyle = '#e4e4e7';
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.moveTo(innerX + 24, totalY);
    ctx.lineTo(innerX + innerW - 24, totalY);
    ctx.stroke();

    ctx.textAlign = 'left';
    ctx.fillStyle = '#09090b';
    ctx.font = `700 22px ${SANS_FONT}`;
    ctx.fillText('Total Paid', innerX + 28, totalY + 40);

    ctx.textAlign = 'right';
    ctx.fillStyle = '#047857';
    ctx.font = `700 24px ${SANS_FONT}`;
    ctx.fillText(input.amountLabel, innerX + innerW - 28, totalY + 40);

    // Transaction details card
    y += summaryH + 54;
    ctx.textAlign = 'left';
    ctx.fillStyle = '#71717a';
    ctx.font = `700 16px ${SANS_FONT}`;
    ctx.fillText('TRANSACTION DETAILS', innerX, y);

    const rows: Array<{
        label: string;
        value: string;
        mono?: boolean;
        color?: string;
    }> = [];
    if (input.customerName) {
        rows.push({ label: 'Billed To', value: input.customerName });
    }
    if (input.receiptEmail) {
        rows.push({ label: 'Receipt Sent To', value: input.receiptEmail });
    }
    rows.push({ label: 'Payment Method', value: input.provider });
    if (input.invoiceNumber) {
        rows.push({
            label: 'Invoice Number',
            value: input.invoiceNumber,
            mono: true,
        });
    }
    rows.push({
        label: 'Transaction Reference',
        value: input.reference,
        mono: true,
    });
    rows.push({ label: 'Date & Time', value: input.paidAtLabel });
    rows.push({ label: 'Status', value: 'Paid', color: '#047857' });

    y += 22;
    const rowH = 62;
    const detailsH = rows.length * rowH;
    roundRect(ctx, innerX, y, innerW, detailsH, 20);
    ctx.fillStyle = '#fafafa';
    ctx.fill();
    ctx.strokeStyle = '#e4e4e7';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    rows.forEach((row, index) => {
        const ry = y + index * rowH;
        if (index > 0) {
            ctx.strokeStyle = '#ececef';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.moveTo(innerX + 24, ry);
            ctx.lineTo(innerX + innerW - 24, ry);
            ctx.stroke();
        }

        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = '#71717a';
        ctx.font = `500 19px ${SANS_FONT}`;
        ctx.fillText(row.label, innerX + 28, ry + rowH / 2);

        ctx.textAlign = 'right';
        ctx.fillStyle = row.color ?? '#09090b';
        ctx.font = row.mono ? `600 18px ${MONO_FONT}` : `600 19px ${SANS_FONT}`;
        ctx.fillText(row.value, innerX + innerW - 28, ry + rowH / 2);
    });

    // Footer anchored cleanly near bottom of card
    const footerY = cardY + cardH - 110;
    ctx.strokeStyle = '#e4e4e7';
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.moveTo(innerX, footerY - 34);
    ctx.lineTo(innerX + innerW, footerY - 34);
    ctx.stroke();

    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#047857';
    ctx.font = `600 18px ${SANS_FONT}`;
    ctx.fillText(
        'Verified Electronic Receipt  ·  One-time payment  ·  No recurring charges',
        PAGE_WIDTH / 2,
        footerY,
    );

    ctx.fillStyle = '#71717a';
    ctx.font = `400 16px ${SANS_FONT}`;
    ctx.fillText(
        `Thank you for learning with ${input.schoolName || 'LSI Engine'}. Keep this receipt for your records.`,
        PAGE_WIDTH / 2,
        footerY + 32,
    );

    ctx.fillStyle = '#a1a1aa';
    ctx.font = `400 14px ${MONO_FONT}`;
    ctx.fillText(
        input.invoiceNumber
            ? `${input.invoiceNumber}  ·  ${input.reference}`
            : input.reference,
        PAGE_WIDTH / 2,
        footerY + 62,
    );

    return canvas;
}

export async function downloadReceiptPdf(
    input: ReceiptPdfInput,
): Promise<string> {
    const canvas = renderReceiptCanvas(input);
    const dataUrl = canvas.toDataURL('image/png', 1.0);
    const safeName = (
        input.invoiceNumber ||
        input.reference ||
        'LSI-Receipt'
    ).replace(/[^a-zA-Z0-9_-]/g, '');

    const html2pdf = (await import('html2pdf.js')).default;
    const dummy = document.createElement('div');
    const worker = html2pdf()
        .set({
            margin: 0,
            filename: `${safeName}.pdf`,
            jsPDF: {
                unit: 'in',
                format: 'letter',
                orientation: 'portrait',
            },
        })
        .from(dummy)
        .toPdf();

    const pdf = (await worker.get('pdf')) as {
        addImage: (
            imageData: string,
            format: string,
            x: number,
            y: number,
            w: number,
            h: number,
        ) => void;
        save: (filename: string) => void;
    };

    pdf.addImage(dataUrl, 'PNG', 0, 0, 8.5, 11);
    pdf.save(`${safeName}.pdf`);

    return dataUrl;
}
