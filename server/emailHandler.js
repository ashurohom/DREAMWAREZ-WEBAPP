import nodemailer from 'nodemailer';
import dotenv from 'dotenv';

dotenv.config();

/**
 * Escapes HTML special characters for safe email rendering
 */
function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/**
 * Strips duplicated wrapper text ("Position applied: ... CV attachment: ...") from career messages
 */
function normalizeCareerContent({ serviceArea, designation, message, fileName }) {
  const positionRaw = (serviceArea || designation || '').trim();
  let cleanMessage = (message || '').trim();

  if (cleanMessage) {
    if (fileName || /\bCV attachment:/i.test(cleanMessage)) {
      cleanMessage = cleanMessage.replace(/(?:\.\s*|\s+)CV attachment:\s*.*$/i, '').trim();
    }
    if (/^Position applied:\s*/i.test(cleanMessage)) {
      cleanMessage = cleanMessage.replace(/^Position applied:\s*/i, '').trim();
    }
  }

  const hasDistinctPositionAndNote = Boolean(
    positionRaw && cleanMessage && cleanMessage !== positionRaw
  );
  const noteText = cleanMessage || positionRaw;

  const firstLine = (positionRaw || 'Career Opportunity').split(/\r?\n/)[0].trim();
  const subjectPosition = firstLine.length > 60
    ? `${firstLine.slice(0, 57).trimEnd()}...`
    : firstLine;

  return {
    positionRaw,
    noteText,
    hasDistinctPositionAndNote,
    subjectPosition,
  };
}

/**
 * Creates and returns a Nodemailer transporter configured with environment credentials
 */
export function getMailTransporter() {
  const user = process.env.EMAIL_HOST_USER;
  const rawPass = process.env.EMAIL_HOST_PASSWORD || '';
  const pass = rawPass.replace(/\s+/g, '');

  if (!user || !pass) {
    throw new Error('EMAIL_HOST_USER and EMAIL_HOST_PASSWORD must be configured in environment variables');
  }

  return nodemailer.createTransport({
    service: 'gmail',
    auth: {
      user,
      pass,
    },
  });
}

/**
 * Formats and sends an email notification to company admin when a user submits an inquiry
 */
export async function sendEnquiryEmail({
  name,
  email,
  phone,
  company,
  serviceArea,
  designation,
  message,
  fileName,
  fileAttachment,
  formType = 'Website Contact Form'
}) {
  // Server-side validation
  if (!name || typeof name !== 'string' || name.trim().length < 2) {
    throw new Error('Valid name is required (minimum 2 characters)');
  }

  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  if (!email || typeof email !== 'string' || !emailRegex.test(email.trim())) {
    throw new Error('Valid email address is required');
  }

  const rawPhoneDigits = (phone || '').toString().replace(/\D/g, '');
  if (rawPhoneDigits.length < 10 || rawPhoneDigits.length > 15) {
    throw new Error('Valid phone number is required (10 to 15 digits)');
  }

  const transporter = getMailTransporter();
  const hostUser = process.env.EMAIL_HOST_USER;
  const adminEmail = process.env.ADMIN_NOTIFICATION_EMAIL || process.env.VITE_ADMIN_NOTIFICATION_EMAIL || hostUser;

  const submittedAt = new Date().toLocaleString('en-IN', {
    timeZone: 'Asia/Kolkata',
    dateStyle: 'full',
    timeStyle: 'medium',
  });

  const isCareer = formType?.toLowerCase().includes('career') || formType?.toLowerCase().includes('job') || Boolean(fileName);

  const careerContent = isCareer
    ? normalizeCareerContent({ serviceArea, designation, message, fileName })
    : null;

  const subject = isCareer
    ? `[Job Application] ${name || 'Candidate'} - ${careerContent.subjectPosition}`
    : `[New Website Inquiry] ${name || 'Prospective Client'} - ${serviceArea || 'General Inquiry'}`;

  const headerBadge = isCareer ? 'Dreamwarez Career Application' : 'Dreamwarez Website Lead';
  const headerTitle = isCareer ? 'New Job Application' : 'New Client Inquiry';
  const headerSubtitle = isCareer
    ? `A candidate has submitted a job application via the website ${escapeHtml(formType)}.`
    : `A visitor has submitted a new inquiry via the website ${escapeHtml(formType)}.`;

  const labelStyle = 'font-weight: 600; color: #64748b; width: 35%; background-color: #f8fafc; padding: 12px 16px; border-bottom: 1px solid #f1f5f9; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word;';
  const valueStyle = 'font-weight: 500; color: #0f172a; width: 65%; padding: 12px 16px; border-bottom: 1px solid #f1f5f9; vertical-align: top; word-wrap: break-word; overflow-wrap: anywhere; word-break: break-word;';
  const lastLabelStyle = 'font-weight: 600; color: #64748b; width: 35%; background-color: #f8fafc; padding: 12px 16px; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word;';
  const lastValueStyle = 'font-weight: 500; color: #0f172a; width: 65%; padding: 12px 16px; vertical-align: top; word-wrap: break-word; overflow-wrap: anywhere; word-break: break-word;';
  const linkStyle = 'color: #0284c7; text-decoration: none; font-weight: 600; word-break: break-all; overflow-wrap: anywhere;';

  const detailsRows = isCareer
    ? `
        <tr>
          <td class="label" style="${labelStyle}">Candidate Name</td>
          <td class="value" style="${valueStyle}"><strong>${escapeHtml(name || 'N/A')}</strong></td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Email Address</td>
          <td class="value" style="${valueStyle}"><a href="mailto:${escapeHtml(email || '')}" style="${linkStyle}">${escapeHtml(email || 'N/A')}</a></td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Phone Number</td>
          <td class="value" style="${valueStyle}"><a href="tel:${escapeHtml(phone || '')}" style="${linkStyle}">${escapeHtml(phone || 'N/A')}</a></td>
        </tr>
        ${careerContent.hasDistinctPositionAndNote ? `
        <tr>
          <td class="label" style="${labelStyle}">Position Applied For</td>
          <td class="value" style="${valueStyle}"><span class="pill-badge" style="display: inline-block; max-width: 100%; background: #e0f2fe; color: #0369a1; padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 13px; line-height: 1.4; word-wrap: break-word; overflow-wrap: break-word; box-sizing: border-box;">${escapeHtml(careerContent.positionRaw)}</span></td>
        </tr>
        ` : ''}
        <tr>
          <td class="label" style="${labelStyle}">Resume / CV File</td>
          <td class="value" style="${valueStyle}"><strong>${escapeHtml(fileName || 'Attached')}</strong></td>
        </tr>
        <tr>
          <td class="label" style="${lastLabelStyle}">Submission Date</td>
          <td class="value" style="${lastValueStyle}">${escapeHtml(submittedAt)}</td>
        </tr>
    `
    : `
        <tr>
          <td class="label" style="${labelStyle}">Full Name</td>
          <td class="value" style="${valueStyle}"><strong>${escapeHtml(name || 'N/A')}</strong></td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Email Address</td>
          <td class="value" style="${valueStyle}"><a href="mailto:${escapeHtml(email || '')}" style="${linkStyle}">${escapeHtml(email || 'N/A')}</a></td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Phone Number</td>
          <td class="value" style="${valueStyle}"><a href="tel:${escapeHtml(phone || '')}" style="${linkStyle}">${escapeHtml(phone || 'N/A')}</a></td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Company Name</td>
          <td class="value" style="${valueStyle}">${escapeHtml(company || 'N/A')}</td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Service Area</td>
          <td class="value" style="${valueStyle}"><span class="pill-badge" style="display: inline-block; max-width: 100%; background: #e0f2fe; color: #0369a1; padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 13px; line-height: 1.4; word-wrap: break-word; overflow-wrap: break-word; box-sizing: border-box;">${escapeHtml(serviceArea || 'General')}</span></td>
        </tr>
        <tr>
          <td class="label" style="${labelStyle}">Designation / Role</td>
          <td class="value" style="${valueStyle}">${escapeHtml(designation || 'N/A')}</td>
        </tr>
        <tr>
          <td class="label" style="${lastLabelStyle}">Submission Date</td>
          <td class="value" style="${lastValueStyle}">${escapeHtml(submittedAt)}</td>
        </tr>
    `;

  const messageBoxTitle = isCareer ? 'Candidate Cover / Position Note:' : 'Project Requirements & Scope:';
  const defaultMessage = isCareer ? 'No additional note provided.' : 'No additional message provided.';
  const finalMessage = isCareer ? (careerContent.noteText || defaultMessage) : (message || defaultMessage);

  const htmlContent = `
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>${escapeHtml(subject)}</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 16px; color: #1e293b; -webkit-text-size-adjust: 100%; }
    .container { width: 100%; max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05); box-sizing: border-box; }
    .header { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #ffffff; padding: 32px 28px; text-align: left; }
    .badge { display: inline-block; background: rgba(14, 165, 233, 0.2); color: #38bdf8; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; padding: 4px 10px; border-radius: 9999px; margin-bottom: 12px; }
    .title { margin: 0 0 8px 0; font-size: 22px; font-weight: 800; color: #ffffff; }
    .subtitle { margin: 0; font-size: 13px; color: #94a3b8; line-height: 1.5; }
    .content { padding: 28px; }
    .table-container { width: 100%; max-width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; margin-bottom: 24px; border: 1px solid #f1f5f9; border-radius: 12px; overflow: hidden; }
    .table-container td { padding: 12px 16px; font-size: 14px; border-bottom: 1px solid #f1f5f9; vertical-align: top; word-wrap: break-word; overflow-wrap: anywhere; word-break: break-word; }
    .table-container tr:last-child td { border-bottom: none; }
    .label { font-weight: 600; color: #64748b; width: 35%; background-color: #f8fafc; }
    .value { font-weight: 500; color: #0f172a; width: 65%; }
    .value a { color: #0284c7; text-decoration: none; font-weight: 600; word-break: break-all; overflow-wrap: anywhere; }
    .message-box { background-color: #f8fafc; border-left: 4px solid #0ea5e9; border-radius: 0 12px 12px 0; padding: 16px 20px; margin-top: 8px; box-sizing: border-box; }
    .message-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #0369a1; margin: 0 0 8px 0; }
    .message-text { font-size: 14px; line-height: 1.6; color: #334155; margin: 0; white-space: pre-wrap; word-wrap: break-word; overflow-wrap: break-word; }
    .footer { padding: 20px 28px; background-color: #f8fafc; border-top: 1px solid #f1f5f9; text-align: center; font-size: 12px; color: #94a3b8; line-height: 1.5; }
    @media only screen and (max-width: 600px) {
      body { padding: 8px !important; }
      .container { width: 100% !important; border-radius: 12px !important; }
      .header { padding: 22px 16px !important; }
      .title { font-size: 20px !important; }
      .content { padding: 18px 16px !important; }
      .table-container { margin-bottom: 18px !important; }
      .table-container, .table-container tbody, .table-container tr { display: block !important; width: 100% !important; }
      .table-container td { display: block !important; width: 100% !important; box-sizing: border-box !important; }
      .table-container td.label { padding: 10px 14px 2px 14px !important; border-bottom: none !important; font-size: 11px !important; text-transform: uppercase !important; letter-spacing: 0.04em !important; }
      .table-container td.value { padding: 2px 14px 12px 14px !important; font-size: 14px !important; }
      .message-box { padding: 14px 16px !important; }
      .message-text { font-size: 14px !important; line-height: 1.6 !important; }
      .footer { padding: 16px !important; }
    }
  </style>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 16px; color: #1e293b; -webkit-text-size-adjust: 100%;">
  <div class="container" style="width: 100%; max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05); box-sizing: border-box;">
    <div class="header" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #ffffff; padding: 32px 28px; text-align: left;">
      <div class="badge" style="display: inline-block; background: rgba(14, 165, 233, 0.2); color: #38bdf8; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; padding: 4px 10px; border-radius: 9999px; margin-bottom: 12px;">${escapeHtml(headerBadge)}</div>
      <h1 class="title" style="margin: 0 0 8px 0; font-size: 22px; font-weight: 800; color: #ffffff;">${escapeHtml(headerTitle)}</h1>
      <p class="subtitle" style="margin: 0; font-size: 13px; color: #94a3b8; line-height: 1.5;">${headerSubtitle}</p>
    </div>

    <div class="content" style="padding: 28px;">
      <table class="table-container" width="100%" cellpadding="0" cellspacing="0" border="0" style="width: 100%; max-width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; margin-bottom: 24px; border: 1px solid #f1f5f9; border-radius: 12px; overflow: hidden; font-size: 14px;">
        ${detailsRows}
      </table>

      <div class="message-box" style="background-color: #f8fafc; border-left: 4px solid #0ea5e9; border-radius: 0 12px 12px 0; padding: 16px 20px; margin-top: 8px; box-sizing: border-box;">
        <p class="message-title" style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #0369a1; margin: 0 0 8px 0;">${escapeHtml(messageBoxTitle)}</p>
        <p class="message-text" style="font-size: 14px; line-height: 1.6; color: #334155; margin: 0; white-space: pre-wrap; word-wrap: break-word; overflow-wrap: break-word;">${escapeHtml(finalMessage)}</p>
      </div>
    </div>

    <div class="footer" style="padding: 20px 28px; background-color: #f8fafc; border-top: 1px solid #f1f5f9; text-align: center; font-size: 12px; color: #94a3b8; line-height: 1.5;">
      <p style="margin: 0 0 4px 0;">This email was sent automatically from <strong>Dreamwarez Website ${escapeHtml(formType)}</strong>.</p>
      <p style="margin: 0;">Hit "Reply" to respond directly to <a href="mailto:${escapeHtml(email || '')}" style="color: #0284c7; text-decoration: none;">${escapeHtml(name || 'the sender')}</a>.</p>
    </div>
  </div>
</body>
</html>
  `;

  const textContent = isCareer
    ? `
=============================================
NEW JOB APPLICATION - DREAMWAREZ
=============================================
Candidate Name: ${name || 'N/A'}
Email: ${email || 'N/A'}
Phone: ${phone || 'N/A'}${careerContent.hasDistinctPositionAndNote ? `\nPosition Applying For: ${careerContent.positionRaw}` : ''}
Resume / CV File: ${fileName || 'N/A'}
Submitted At: ${submittedAt}

Candidate Cover / Position Note:
${careerContent.noteText || 'N/A'}
=============================================
    `.trim()
    : `
=============================================
NEW WEBSITE INQUIRY - DREAMWAREZ
=============================================
Full Name: ${name || 'N/A'}
Email: ${email || 'N/A'}
Phone: ${phone || 'N/A'}
Company: ${company || 'N/A'}
Service Area: ${serviceArea || 'N/A'}
Designation: ${designation || 'N/A'}
Submitted At: ${submittedAt}

Message / Requirements:
${message || 'N/A'}
=============================================
    `.trim();

  const mailOptions = {
    from: `"Dreamwarez Website" <${hostUser}>`,
    to: adminEmail,
    replyTo: email ? `${name || (isCareer ? 'Candidate' : 'Client')} <${email}>` : hostUser,
    subject,
    text: textContent,
    html: htmlContent,
  };

  if (fileAttachment && fileAttachment.filename && fileAttachment.content) {
    try {
      const base64Data = fileAttachment.content.includes(';base64,')
        ? fileAttachment.content.split(';base64,')[1]
        : fileAttachment.content;
      mailOptions.attachments = [
        {
          filename: fileAttachment.filename,
          content: base64Data,
          encoding: 'base64'
        }
      ];
    } catch (attErr) {
      console.warn('Could not attach file to email:', attErr);
    }
  }

  const info = await transporter.sendMail(mailOptions);
  return { success: true, messageId: info.messageId };
}
