<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="x-apple-disable-message-reformatting">
  <meta name="format-detection" content="telephone=no,address=no,email=no,date=no">
  <title>{{ $d['subject'] }}</title>
  <!--[if mso]>
  <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
  <style>table,td,div,p,a,h1{font-family:Arial,sans-serif !important;}</style>
  <![endif]-->
  <style>
    @media screen and (max-width: 620px) {
      .fs-pad { padding-left: 20px !important; padding-right: 20px !important; }
      .fs-title { font-size: 22px !important; line-height: 28px !important; }
    }
  </style>
</head>
<body style="margin:0;padding:0;word-spacing:normal;background-color:#f7f6f1;">
  <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">{{ $d['preheader'] ?? '' }}&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
  <div role="article" aria-roledescription="email" lang="en" style="text-size-adjust:100%;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;background-color:#f7f6f1;">
    <table role="presentation" width="100%" style="width:100%;border:none;border-spacing:0;background-color:#f7f6f1;">
      <tr>
        <td align="center" style="padding:24px 10px;">
          <!--[if mso]><table role="presentation" align="center" width="600" style="width:600px;"><tr><td><![endif]-->
          <table role="presentation" style="width:100%;max-width:600px;border:none;border-spacing:0;text-align:left;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:24px;color:#18231e;">

            <!-- Brand bar -->
            <tr>
              <td class="fs-pad" style="padding:18px 32px;background-color:#134d39;border-radius:10px 10px 0 0;">
                <table role="presentation" style="border:none;border-spacing:0;">
                  <tr>
                    <td style="padding:0 12px 0 0;vertical-align:middle;">
                      <a href="{{ $d['web_url'] }}" target="_blank" style="text-decoration:none;"><img src="{{ $d['logo_url'] }}" width="40" height="40" alt="JFS" style="display:block;width:40px;height:40px;border:0;border-radius:4px;background:#ffffff;"></a>
                    </td>
                    <td style="vertical-align:middle;font-size:17px;line-height:22px;font-weight:bold;color:#ffffff;">
                      <a href="{{ $d['web_url'] }}" target="_blank" style="color:#ffffff;text-decoration:none;">{{ $d['brand_name'] }}</a>
                    </td>
                  </tr>
                </table>
              </td>
            </tr>

            @if(!empty($d['image_url']))
            <tr>
              <td style="padding:0;background-color:#ffffff;line-height:0;font-size:0;">
                @if(($d['kind'] ?? '') === 'post')<a href="{{ $d['cta_url'] }}" target="_blank" style="text-decoration:none;">@endif
                <img src="{{ $d['image_url'] }}" width="600" alt="" style="display:block;width:100%;max-width:600px;height:auto;border:0;">
                @if(($d['kind'] ?? '') === 'post')</a>@endif
              </td>
            </tr>
            @endif

            <!-- Body -->
            <tr>
              <td class="fs-pad" style="padding:32px 32px 8px 32px;background-color:#ffffff;">
                @if(!empty($d['eyebrow']))
                <p style="margin:0 0 10px 0;font-size:12px;line-height:16px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#1f7a4d;">{{ $d['eyebrow'] }}@if(!empty($d['meta'])) <span style="color:#5f6e66;font-weight:normal;letter-spacing:0;text-transform:none;">&nbsp;·&nbsp;{{ $d['meta'] }}</span>@endif</p>
                @endif
                <h1 class="fs-title" style="margin:0 0 16px 0;font-size:24px;line-height:31px;font-weight:bold;color:#18231e;">{{ $d['title'] }}</h1>

                @if(($d['kind'] ?? '') === 'post')
                  @if(!empty($d['authors']))
                  <p style="margin:0 0 16px 0;font-size:14px;line-height:21px;color:#5f6e66;">{{ $d['authors'] }}</p>
                  @endif
                  @if(!empty($d['excerpt']))
                  <p style="margin:0 0 16px 0;font-size:15px;line-height:24px;color:#33413a;">{{ $d['excerpt'] }}</p>
                  @endif
                  @if(!empty($d['doi']))
                  <p style="margin:0 0 8px 0;font-size:13px;line-height:20px;color:#5f6e66;">DOI: <a href="{{ $d['doi_url'] }}" target="_blank" style="color:#17613f;text-decoration:underline;">{{ $d['doi'] }}</a></p>
                  @endif
                @else
                  <div style="font-size:16px;line-height:25px;color:#33413a;">{!! $d['body_html'] !!}</div>
                @endif
              </td>
            </tr>

            @if(($d['kind'] ?? '') === 'post')
            <tr>
              <td class="fs-pad" style="padding:16px 32px 32px 32px;background-color:#ffffff;">
                <table role="presentation" style="border:none;border-spacing:0;">
                  <tr>
                    <td style="border-radius:8px;background-color:#17613f;">
                      <a href="{{ $d['cta_url'] }}" target="_blank" style="display:inline-block;padding:12px 26px;font-size:15px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">{{ $d['cta_label'] }}</a>
                    </td>
                    @if(!empty($d['pdf_url']))
                    <td style="padding-left:16px;font-size:14px;">
                      <a href="{{ $d['pdf_url'] }}" target="_blank" style="color:#17613f;text-decoration:underline;font-weight:bold;">Full text (PDF)</a>
                    </td>
                    @endif
                  </tr>
                </table>
              </td>
            </tr>
            @else
            <tr><td style="padding:0 0 24px 0;background-color:#ffffff;line-height:0;font-size:0;">&nbsp;</td></tr>
            @endif

            <!-- Footer -->
            <tr>
              <td class="fs-pad" style="padding:22px 32px;background-color:#eef3ef;border-radius:0 0 10px 10px;font-size:12px;line-height:18px;color:#5f6e66;text-align:center;">
                <p style="margin:0 0 6px 0;"><a href="{{ $d['web_url'] }}" target="_blank" style="color:#17613f;text-decoration:none;font-weight:bold;">{{ $d['brand_name'] }}</a>@if(!empty($d['contact_email'])) &nbsp;·&nbsp; <a href="mailto:{{ $d['contact_email'] }}" style="color:#5f6e66;text-decoration:none;">{{ $d['contact_email'] }}</a>@endif</p>
                <p style="margin:0 0 6px 0;">You are receiving this email because you subscribed to the {{ $d['brand_name'] }} newsletter.</p>
                <p style="margin:0;"><a href="{{ $d['unsubscribe_url'] }}" target="_blank" style="color:#5f6e66;text-decoration:underline;">Unsubscribe</a></p>
              </td>
            </tr>
          </table>
          <!--[if mso]></td></tr></table><![endif]-->
        </td>
      </tr>
    </table>
  </div>
</body>
</html>
