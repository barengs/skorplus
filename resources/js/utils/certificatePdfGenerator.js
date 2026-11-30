/**
 * Frontend PDF Certificate Generator for SkorPluss Learning Center.
 *
 * Renders the certificate onto a high-resolution A4-landscape HTML5 Canvas
 * and packages it directly into a downloadable PDF 1.4 binary in the browser
 * without relying on `window.print()`.
 */

const CANVAS_WIDTH = 2000;
const CANVAS_HEIGHT = 1414;
const PDF_PAGE_WIDTH_PT = 841.89; // A4 Landscape width in points
const PDF_PAGE_HEIGHT_PT = 595.28; // A4 Landscape height in points

/**
 * Load an image element cleanly with a Promise.
 *
 * @param {string} src
 * @returns {Promise<HTMLImageElement | null>}
 */
function loadImage(src) {
  return new Promise((resolve) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => resolve(img);
    img.onerror = () => resolve(null);
    img.src = src;
  });
}

/**
 * Draw a rounded rectangle path.
 */
function roundRectPath(ctx, x, y, width, height, radius) {
  const r = Math.min(radius, width / 2, height / 2);
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.lineTo(x + width - r, y);
  ctx.quadraticCurveTo(x + width, y, x + width, y + r);
  ctx.lineTo(x + width, y + height - r);
  ctx.quadraticCurveTo(x + width, y + height, x + width - r, y + height);
  ctx.lineTo(x + r, y + height);
  ctx.quadraticCurveTo(x, y + height, x, y + height - r);
  ctx.lineTo(x, y + r);
  ctx.quadraticCurveTo(x, y, x + r, y);
  ctx.closePath();
}

/**
 * Draw text with custom letter spacing centered at (centerX, y).
 */
function drawSpacedCenteredText(ctx, text, centerX, y, letterSpacing) {
  const chars = Array.from(text);
  const widths = chars.map((ch) => ctx.measureText(ch).width);
  const totalWidth = widths.reduce((sum, w) => sum + w, 0) + letterSpacing * Math.max(0, chars.length - 1);

  let cursorX = centerX - totalWidth / 2;
  const prevAlign = ctx.textAlign;
  ctx.textAlign = 'left';

  for (let i = 0; i < chars.length; i += 1) {
    ctx.fillText(chars[i], cursorX, y);
    cursorX += widths[i] + letterSpacing;
  }

  ctx.textAlign = prevAlign;
}

/**
 * Wrap text into lines fitting within maxWidth.
 *
 * @returns {string[]}
 */
function wrapText(ctx, text, maxWidth) {
  const words = String(text || '').trim().split(/\s+/);
  const lines = [];
  let current = '';

  for (const word of words) {
    const candidate = current ? `${current} ${word}` : word;
    if (ctx.measureText(candidate).width <= maxWidth) {
      current = candidate;
    } else {
      if (current) lines.push(current);
      current = word;
    }
  }
  if (current) lines.push(current);
  return lines;
}

/**
 * Draw the official SkorPluss verified seal at (cx, cy).
 */
function drawVerifiedSeal(ctx, cx, cy, radius) {
  ctx.save();

  // Soft outer glow
  ctx.shadowColor = 'rgba(0, 0, 0, 0.45)';
  ctx.shadowBlur = 24;
  ctx.shadowOffsetY = 8;

  const sealGrad = ctx.createLinearGradient(cx - radius, cy - radius, cx + radius, cy + radius);
  sealGrad.addColorStop(0, 'rgba(245, 158, 11, 0.28)');
  sealGrad.addColorStop(0.5, 'rgba(217, 119, 6, 0.35)');
  sealGrad.addColorStop(1, 'rgba(69, 26, 3, 0.8)');

  ctx.beginPath();
  ctx.arc(cx, cy, radius, 0, Math.PI * 2);
  ctx.fillStyle = sealGrad;
  ctx.fill();

  ctx.shadowColor = 'transparent';
  ctx.shadowBlur = 0;
  ctx.shadowOffsetY = 0;

  // Outer gold ring
  ctx.beginPath();
  ctx.arc(cx, cy, radius, 0, Math.PI * 2);
  ctx.lineWidth = 4;
  ctx.strokeStyle = 'rgba(251, 191, 36, 0.9)';
  ctx.stroke();

  // Inner double ring
  ctx.beginPath();
  ctx.arc(cx, cy, radius - 9, 0, Math.PI * 2);
  ctx.lineWidth = 1.5;
  ctx.strokeStyle = 'rgba(251, 191, 36, 0.65)';
  ctx.stroke();

  // Award medal icon (circle + two ribbons)
  const iconY = cy - 24;
  ctx.fillStyle = '#fbbf24';
  ctx.beginPath();
  ctx.arc(cx, iconY, 13, 0, Math.PI * 2);
  ctx.fill();

  ctx.beginPath();
  ctx.arc(cx, iconY, 7, 0, Math.PI * 2);
  ctx.fillStyle = '#78350f';
  ctx.fill();

  // Left & right ribbons
  ctx.fillStyle = '#fbbf24';
  ctx.beginPath();
  ctx.moveTo(cx - 9, iconY + 10);
  ctx.lineTo(cx - 14, iconY + 26);
  ctx.lineTo(cx - 6, iconY + 22);
  ctx.lineTo(cx - 1, iconY + 26);
  ctx.lineTo(cx - 2, iconY + 11);
  ctx.closePath();
  ctx.fill();

  ctx.beginPath();
  ctx.moveTo(cx + 9, iconY + 10);
  ctx.lineTo(cx + 14, iconY + 26);
  ctx.lineTo(cx + 6, iconY + 22);
  ctx.lineTo(cx + 1, iconY + 26);
  ctx.lineTo(cx + 2, iconY + 11);
  ctx.closePath();
  ctx.fill();

  // Seal text
  ctx.fillStyle = '#fcd34d';
  ctx.font = '900 18px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  drawSpacedCenteredText(ctx, 'VERIFIED', cx, cy + 28, 2.5);

  ctx.fillStyle = 'rgba(251, 191, 36, 0.9)';
  ctx.font = '700 13px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  drawSpacedCenteredText(ctx, 'SKORPLUSS', cx, cy + 48, 2);

  ctx.restore();
}

/**
 * Package a JPEG byte array into a spec-compliant PDF 1.4 binary Blob.
 *
 * @param {Uint8Array} jpegBytes
 * @param {number} imgWidth
 * @param {number} imgHeight
 * @returns {Blob}
 */
function buildPdfFromJpeg(jpegBytes, imgWidth, imgHeight) {
  const encoder = new TextEncoder();
  const chunks = [];
  const offsets = [0]; // object 0 is free entry
  let byteLength = 0;

  const pushBytes = (bytes) => {
    chunks.push(bytes);
    byteLength += bytes.length;
  };

  const pushText = (str) => {
    pushBytes(encoder.encode(str));
  };

  const w = PDF_PAGE_WIDTH_PT.toFixed(2);
  const h = PDF_PAGE_HEIGHT_PT.toFixed(2);
  const contentStream = `q\n${w} 0 0 ${h} 0 0 cm\n/Im0 Do\nQ\n`;
  const contentBytes = encoder.encode(contentStream);

  // Header (with binary comment bytes)
  pushText('%PDF-1.4\n');
  pushBytes(new Uint8Array([0x25, 0xe2, 0xe3, 0xcf, 0xd3, 0x0a]));

  // 1: Catalog
  offsets.push(byteLength);
  pushText('1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n');

  // 2: Pages
  offsets.push(byteLength);
  pushText('2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n');

  // 3: Page
  offsets.push(byteLength);
  pushText(
    `3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${w} ${h}] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>\nendobj\n`
  );

  // 4: Image XObject (DCTDecode JPEG)
  offsets.push(byteLength);
  pushText(
    `4 0 obj\n<< /Type /XObject /Subtype /Image /Width ${imgWidth} /Height ${imgHeight} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpegBytes.length} >>\nstream\n`
  );
  pushBytes(jpegBytes);
  pushText('\nendstream\nendobj\n');

  // 5: Page Content Stream
  offsets.push(byteLength);
  pushText(`5 0 obj\n<< /Length ${contentBytes.length} >>\nstream\n`);
  pushBytes(contentBytes);
  pushText('endstream\nendobj\n');

  // Cross-reference table
  const xrefOffset = byteLength;
  pushText(`xref\n0 ${offsets.length}\n`);
  pushText('0000000000 65535 f \n');
  for (let i = 1; i < offsets.length; i += 1) {
    pushText(`${String(offsets[i]).padStart(10, '0')} 00000 n \n`);
  }

  // Trailer
  pushText(
    `trailer\n<< /Size ${offsets.length} /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF\n`
  );

  return new Blob(chunks, { type: 'application/pdf' });
}

/**
 * Render the SkorPluss Certificate and trigger an immediate PDF download.
 *
 * @param {object} data
 * @param {string} data.studentName
 * @param {string} data.schoolName
 * @param {string} data.courseTitle
 * @param {string} data.instructorName
 * @param {string} data.completionDate
 * @param {string} data.certNumber
 */
export async function generateCertificatePdf({
  studentName,
  schoolName,
  courseTitle,
  instructorName,
  completionDate,
  certNumber,
}) {
  if (document.fonts && document.fonts.ready) {
    await document.fonts.ready;
  }

  const canvas = document.createElement('canvas');
  canvas.width = CANVAS_WIDTH;
  canvas.height = CANVAS_HEIGHT;
  const ctx = canvas.getContext('2d');

  // 1. Base linear gradient background
  const bgLinear = ctx.createLinearGradient(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);
  bgLinear.addColorStop(0, '#051329');
  bgLinear.addColorStop(0.28, '#071938');
  bgLinear.addColorStop(0.52, '#112240');
  bgLinear.addColorStop(0.78, '#38200e');
  bgLinear.addColorStop(1, '#78350f');
  ctx.fillStyle = bgLinear;
  ctx.fillRect(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);

  // Radial glow: top-left deep navy
  const navyGlow = ctx.createRadialGradient(
    CANVAS_WIDTH * 0.1,
    CANVAS_HEIGHT * 0.2,
    0,
    CANVAS_WIDTH * 0.1,
    CANVAS_HEIGHT * 0.2,
    CANVAS_WIDTH * 0.65
  );
  navyGlow.addColorStop(0, 'rgba(30, 58, 138, 0.55)');
  navyGlow.addColorStop(0.6, 'rgba(15, 23, 42, 0.7)');
  navyGlow.addColorStop(1, 'rgba(15, 23, 42, 0)');
  ctx.fillStyle = navyGlow;
  ctx.fillRect(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);

  // Radial glow: bottom-right warm amber
  const amberGlow = ctx.createRadialGradient(
    CANVAS_WIDTH * 0.95,
    CANVAS_HEIGHT * 0.75,
    0,
    CANVAS_WIDTH * 0.95,
    CANVAS_HEIGHT * 0.75,
    CANVAS_WIDTH * 0.65
  );
  amberGlow.addColorStop(0, 'rgba(245, 158, 11, 0.45)');
  amberGlow.addColorStop(0.4, 'rgba(217, 119, 6, 0.3)');
  amberGlow.addColorStop(0.72, 'rgba(180, 83, 9, 0.12)');
  amberGlow.addColorStop(1, 'rgba(180, 83, 9, 0)');
  ctx.fillStyle = amberGlow;
  ctx.fillRect(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);

  // 2. Top-left fluid wave accent
  ctx.save();
  ctx.globalAlpha = 0.4;
  const waveGrad = ctx.createLinearGradient(0, 0, 480, 480);
  waveGrad.addColorStop(0, 'rgba(30, 64, 175, 0.6)');
  waveGrad.addColorStop(1, 'rgba(15, 23, 42, 0)');
  ctx.fillStyle = waveGrad;
  ctx.beginPath();
  ctx.moveTo(0, 0);
  ctx.bezierCurveTo(220, 65, 360, 210, 405, 620);
  ctx.lineTo(0, 620);
  ctx.closePath();
  ctx.fill();

  ctx.fillStyle = 'rgba(30, 58, 138, 0.3)';
  ctx.beginPath();
  ctx.moveTo(0, 0);
  ctx.bezierCurveTo(150, 95, 260, 235, 275, 620);
  ctx.lineTo(0, 620);
  ctx.closePath();
  ctx.fill();
  ctx.restore();

  // 3. Outer gold border & inner double-frame line
  ctx.strokeStyle = 'rgba(245, 158, 11, 0.75)';
  ctx.lineWidth = 6;
  ctx.strokeRect(3, 3, CANVAS_WIDTH - 6, CANVAS_HEIGHT - 6);

  ctx.strokeStyle = 'rgba(251, 191, 36, 0.25)';
  ctx.lineWidth = 2;
  roundRectPath(ctx, 28, 28, CANVAS_WIDTH - 56, CANVAS_HEIGHT - 56, 22);
  ctx.stroke();

  // 4. Decorative gold corner brackets
  const bInset = 42;
  const bLen = 68;
  ctx.strokeStyle = 'rgba(251, 191, 36, 0.9)';
  ctx.lineWidth = 4;
  ctx.beginPath();
  // Top-left
  ctx.moveTo(bInset, bInset + bLen);
  ctx.lineTo(bInset, bInset);
  ctx.lineTo(bInset + bLen, bInset);
  // Top-right
  ctx.moveTo(CANVAS_WIDTH - bInset - bLen, bInset);
  ctx.lineTo(CANVAS_WIDTH - bInset, bInset);
  ctx.lineTo(CANVAS_WIDTH - bInset, bInset + bLen);
  // Bottom-left
  ctx.moveTo(bInset, CANVAS_HEIGHT - bInset - bLen);
  ctx.lineTo(bInset, CANVAS_HEIGHT - bInset);
  ctx.lineTo(bInset + bLen, CANVAS_HEIGHT - bInset);
  // Bottom-right
  ctx.moveTo(CANVAS_WIDTH - bInset - bLen, CANVAS_HEIGHT - bInset);
  ctx.lineTo(CANVAS_WIDTH - bInset, CANVAS_HEIGHT - bInset);
  ctx.lineTo(CANVAS_WIDTH - bInset, CANVAS_HEIGHT - bInset - bLen);
  ctx.stroke();

  // 5. Large centered SKORPLUSS watermark
  ctx.save();
  ctx.fillStyle = 'rgba(255, 255, 255, 0.05)';
  ctx.font = '900 220px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.textBaseline = 'middle';
  drawSpacedCenteredText(ctx, 'SKORPLUSS', CANVAS_WIDTH / 2, CANVAS_HEIGHT / 2 + 10, 30);
  ctx.restore();

  const centerX = CANVAS_WIDTH / 2;

  // 6. Header: Official SkorPluss Full Logo
  const logoImg = await loadImage('/assets/skorpluss_logo_full.png');
  if (logoImg && logoImg.naturalWidth > 0) {
    const logoH = 156;
    const logoW = (logoImg.naturalWidth / logoImg.naturalHeight) * logoH;
    ctx.save();
    ctx.shadowColor = 'rgba(0, 0, 0, 0.45)';
    ctx.shadowBlur = 20;
    ctx.shadowOffsetY = 6;
    ctx.drawImage(logoImg, centerX - logoW / 2, 92, logoW, logoH);
    ctx.restore();
  } else {
    ctx.fillStyle = '#ffffff';
    ctx.font = '900 54px "Plus Jakarta Sans", sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('SkorPluss Learning Center', centerX, 185);
  }

  // Gold gradient divider below logo
  const logoDivider = ctx.createLinearGradient(centerX - 280, 0, centerX + 280, 0);
  logoDivider.addColorStop(0, 'rgba(251, 191, 36, 0)');
  logoDivider.addColorStop(0.5, 'rgba(251, 191, 36, 0.75)');
  logoDivider.addColorStop(1, 'rgba(251, 191, 36, 0)');
  ctx.fillStyle = logoDivider;
  ctx.fillRect(centerX - 280, 276, 560, 2);

  // 7. Certificate Title
  ctx.save();
  ctx.shadowColor = 'rgba(0, 0, 0, 0.35)';
  ctx.shadowBlur = 12;
  ctx.shadowOffsetY = 4;
  ctx.fillStyle = '#ffffff';
  ctx.font = '900 78px Georgia, "Times New Roman", serif';
  drawSpacedCenteredText(ctx, 'SERTIFIKAT KELULUSAN', centerX, 378, 8);
  ctx.restore();

  ctx.fillStyle = 'rgba(253, 230, 138, 0.92)';
  ctx.font = 'italic 30px Georgia, "Times New Roman", serif';
  ctx.textAlign = 'center';
  ctx.fillText('Certificate of Course Completion & Mastery', centerX, 434);

  // 8. Recipient Section
  ctx.fillStyle = '#cbd5e1';
  ctx.font = '600 22px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  drawSpacedCenteredText(ctx, 'DIBERIKAN DENGAN BANGGA KEPADA:', centerX, 526, 5);

  // Student Name (shrinks automatically if very long)
  let nameFontSize = 84;
  ctx.font = `900 ${nameFontSize}px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`;
  while (ctx.measureText(studentName).width > 1580 && nameFontSize > 46) {
    nameFontSize -= 4;
    ctx.font = `900 ${nameFontSize}px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`;
  }
  ctx.save();
  ctx.shadowColor = 'rgba(0, 0, 0, 0.25)';
  ctx.shadowBlur = 8;
  ctx.shadowOffsetY = 2;
  ctx.fillStyle = '#ffffff';
  ctx.textAlign = 'center';
  ctx.fillText(studentName, centerX, 618);
  ctx.restore();

  // Divider below student name
  const nameDivider = ctx.createLinearGradient(centerX - 260, 0, centerX + 260, 0);
  nameDivider.addColorStop(0, 'rgba(203, 213, 225, 0)');
  nameDivider.addColorStop(0.5, 'rgba(203, 213, 225, 0.65)');
  nameDivider.addColorStop(1, 'rgba(203, 213, 225, 0)');
  ctx.fillStyle = nameDivider;
  ctx.fillRect(centerX - 260, 650, 520, 2.5);

  ctx.fillStyle = '#cbd5e1';
  ctx.font = '500 28px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.textAlign = 'center';
  ctx.fillText(schoolName, centerX, 698);

  // 9. English Completion Description (with highlighted 100%)
  const descFont = '400 27px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  const descBoldFont = '700 27px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  const seg1 = 'Has successfully completed with distinction ';
  const seg2 = '(100%)';
  const seg3 = ' the entire curriculum, learning';

  ctx.font = descFont;
  const w1 = ctx.measureText(seg1).width;
  ctx.font = descBoldFont;
  const w2 = ctx.measureText(seg2).width;
  ctx.font = descFont;
  const w3 = ctx.measureText(seg3).width;

  const line1Start = centerX - (w1 + w2 + w3) / 2;
  ctx.textAlign = 'left';
  ctx.fillStyle = '#e2e8f0';
  ctx.font = descFont;
  ctx.fillText(seg1, line1Start, 796);
  ctx.fillStyle = '#fbbf24';
  ctx.font = descBoldFont;
  ctx.fillText(seg2, line1Start + w1, 796);
  ctx.fillStyle = '#e2e8f0';
  ctx.font = descFont;
  ctx.fillText(seg3, line1Start + w1 + w2, 796);

  ctx.textAlign = 'center';
  ctx.fillStyle = '#e2e8f0';
  ctx.fillText('modules, evaluation quizzes, and applied assignments for the course:', centerX, 838);

  // Course Title
  ctx.font = '900 44px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillStyle = '#ffffff';
  const quotedTitle = `“${courseTitle}”`;
  const titleLines = wrapText(ctx, quotedTitle, 1520).slice(0, 2);
  if (titleLines.length === 1) {
    ctx.fillText(titleLines[0], centerX, 926);
  } else {
    ctx.fillText(titleLines[0], centerX, 906);
    ctx.fillText(titleLines[1], centerX, 960);
  }

  // 10. Footer Separator & Metadata
  const footerXLeft = 120;
  const footerXRight = CANVAS_WIDTH - 120;
  ctx.fillStyle = 'rgba(245, 158, 11, 0.25)';
  ctx.fillRect(footerXLeft, 1054, footerXRight - footerXLeft, 2);

  // Left Column: Certificate Number & Issue Date
  ctx.textAlign = 'left';
  ctx.fillStyle = '#94a3b8';
  ctx.font = '600 19px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText('NO. SERTIFIKAT', footerXLeft, 1126);

  ctx.fillStyle = '#f1f5f9';
  ctx.font = '700 24px ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';
  ctx.fillText(certNumber, footerXLeft, 1164);

  ctx.fillStyle = '#94a3b8';
  ctx.font = '600 19px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText('TANGGAL TERBIT', footerXLeft, 1234);

  ctx.fillStyle = '#e2e8f0';
  ctx.font = '600 26px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText(completionDate, footerXLeft, 1274);

  // Center Column: Official Verified Seal
  drawVerifiedSeal(ctx, centerX, 1198, 86);

  // Right Column: Instructor / Tutor
  ctx.textAlign = 'right';
  ctx.fillStyle = '#94a3b8';
  ctx.font = '600 19px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText('TUTOR PENGAMPU', footerXRight, 1126);

  ctx.fillStyle = '#ffffff';
  ctx.font = '700 32px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText(instructorName, footerXRight, 1214);

  ctx.fillStyle = '#94a3b8';
  ctx.font = '400 21px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText('Master Instructor SkorPluss', footerXRight, 1254);

  // 11. Encode canvas as JPEG and package into PDF 1.4
  const jpegBlob = await new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => (blob ? resolve(blob) : reject(new Error('Gagal merender gambar sertifikat.'))),
      'image/jpeg',
      0.96
    );
  });
  const jpegBytes = new Uint8Array(await jpegBlob.arrayBuffer());
  const pdfBlob = buildPdfFromJpeg(jpegBytes, CANVAS_WIDTH, CANVAS_HEIGHT);

  // 12. Trigger file download
  const safeCertNo = String(certNumber || 'sertifikat').replace(/[^a-zA-Z0-9_-]/g, '-');
  const url = URL.createObjectURL(pdfBlob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `Sertifikat-SkorPluss-${safeCertNo}.pdf`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
