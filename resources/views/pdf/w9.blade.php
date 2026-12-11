<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Substitute Form W-9</title>
<style>
  @page { margin: 44px 50px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0E1B3D; line-height: 1.45; }
  h1 { font-size: 17px; margin: 0; } .muted { color: #5B6785; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  td { border: 1px solid #C9D1E3; padding: 6px 8px; vertical-align: top; }
  td.l { width: 34%; background: #F4F6FB; font-weight: bold; }
  .box { border: 1px solid #0E1B3D; padding: 10px 12px; margin-top: 14px; }
  ol { padding-left: 16px; margin: 6px 0; } li { margin-bottom: 4px; }
  .struck { text-decoration: line-through; color: #5B6785; }
</style></head><body>
<h1>Substitute Form W-9</h1>
<p class="muted" style="margin:2px 0 0">Request for Taxpayer Identification Number and Certification · completed electronically on Team to Team Referrals</p>

<table>
  <tr><td class="l">1. Name (as shown on your income tax return)</td><td>{{ $f->legal_name }}</td></tr>
  <tr><td class="l">2. Business name / disregarded entity name</td><td>{{ $f->business_name ?: '—' }}</td></tr>
  <tr><td class="l">3. Federal tax classification</td><td>{{ $classes[$f->tax_class] ?? $f->tax_class }}</td></tr>
  <tr><td class="l">5–6. Address</td><td>{{ $f->address }}<br>{{ $f->city }}, {{ $f->state }} {{ $f->zip }}</td></tr>
  <tr><td class="l">Part I. Taxpayer Identification Number</td><td>{{ $f->tin_type === 'ssn' ? 'Social security number' : 'Employer identification number' }}: <strong>{{ $tin }}</strong></td></tr>
</table>

<div class="box">
  <strong>Part II. Certification</strong>
  <p style="margin:6px 0 0">Under penalties of perjury, I certify that:</p>
  <ol>
    <li>The number shown on this form is my correct taxpayer identification number (or I am waiting for a number to be issued to me); and</li>
    <li class="{{ $f->backup_withholding ? 'struck' : '' }}">I am not subject to backup withholding because (a) I am exempt from backup withholding, or (b) I have not been notified by the Internal Revenue Service (IRS) that I am subject to backup withholding as a result of a failure to report all interest or dividends, or (c) the IRS has notified me that I am no longer subject to backup withholding; and</li>
    <li>I am a U.S. citizen or other U.S. person; and</li>
    <li>The FATCA code(s) entered on this form (if any) indicating that I am exempt from FATCA reporting is correct.</li>
  </ol>
  @if ($f->backup_withholding)
    <p><strong>Item 2 is crossed out:</strong> the signer has been notified by the IRS that they are currently subject to backup withholding.</p>
  @endif
  <p style="margin-top:8px">The Internal Revenue Service does not require your consent to any provision of this document other than the certifications required to avoid backup withholding.</p>
  <table>
    <tr><td class="l">Signature of U.S. person (electronic)</td><td>{{ $f->signed_name }}</td></tr>
    <tr><td class="l">Date</td><td>{{ \Carbon\CarbonImmutable::parse($f->signed_at)->toDayDateTimeString() }} UTC · IP {{ $f->signed_ip }}</td></tr>
  </table>
</div>
<p class="muted" style="margin-top:12px">Signed electronically by typing the signer’s name and confirming the certification above. Shared only with the parties that pay this payee referral fees through Team to Team Referrals. Team to Team does not pay referral fees and does not file information returns.</p>
</body></html>
