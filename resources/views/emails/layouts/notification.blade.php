<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>@yield('email_title', config('app.name'))</title>
    <style type="text/css">
        body {
            margin: 0;
            padding: 0;
            background-color: #f3f5f7;
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }

        table {
            border-collapse: collapse;
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
        }

        img {
            border: 0;
            height: auto;
            line-height: 100%;
            outline: none;
            text-decoration: none;
            -ms-interpolation-mode: bicubic;
        }

        @media only screen and (max-width: 620px) {
            .email-outer-cell {
                padding: 16px 10px !important;
            }

            .email-container {
                width: 100% !important;
                border-radius: 10px !important;
            }

            .email-header-cell,
            .email-body-cell,
            .email-footer-cell {
                padding-left: 18px !important;
                padding-right: 18px !important;
            }

            .email-title {
                font-size: 21px !important;
                line-height: 28px !important;
            }

            .notification-icon-cell {
                width: 42px !important;
                padding-right: 10px !important;
            }

            .email-detail-label,
            .email-detail-value {
                display: block !important;
                width: 100% !important;
                padding-right: 0 !important;
            }

            .email-detail-label {
                padding-bottom: 2px !important;
            }

            .email-detail-value {
                padding-top: 0 !important;
            }
        }
    </style>
</head>

<body style="margin:0; padding:0; background-color:#f3f5f7; font-family:Arial, Helvetica, sans-serif; color:#475467;">
    @hasSection('preheader')
        <div style="display:none; font-size:1px; color:#f3f5f7; line-height:1px; max-height:0px; max-width:0px; opacity:0; overflow:hidden; mso-hide:all;">
            @yield('preheader')
            &#847; &zwnj; &nbsp; &#847; &zwnj; &nbsp; &#847; &zwnj; &nbsp; &#847; &zwnj; &nbsp;
        </div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; background-color:#f3f5f7;">
        <tr>
            <td align="center" class="email-outer-cell" style="padding:32px 16px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" class="email-container" style="width:100%; max-width:600px; background-color:#ffffff; border:1px solid #e4e7ec; border-radius:12px; overflow:hidden;">
                    <!-- Brand Accent -->
                    <tr>
                        <td style="height:5px; line-height:5px; font-size:5px; background-color:#0CAF60;">
                            &nbsp;
                        </td>
                    </tr>

                    <!-- Header -->
                    <tr>
                        <td class="email-header-cell" style="background-color:#ffffff; padding:20px 28px; border-bottom:1px solid #e4e7ec;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" valign="middle" style="padding-right:12px;">
                                        <img src="{{ url(config('assets.icons.logo')) }}" alt="{{ config('app.name') }}" height="40" style="display:block; height:40px; width:auto; max-width:180px; border:0; outline:none; text-decoration:none;">
                                    </td>
                                    <td align="right" valign="middle" style="font-family:Arial, Helvetica, sans-serif; font-size:15px; line-height:22px; font-weight:700; color:#101828; word-break:break-word;">
                                        {{ config('app.name') }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Main Content -->
                    <tr>
                        <td class="email-body-cell" style="background-color:#ffffff; padding:28px 28px 24px; font-family:Arial, Helvetica, sans-serif;">
                            @hasSection('category_label')
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:14px;">
                                    <tr>
                                        <td style="background-color:#ecfdf3; border:1px solid #abefc6; border-radius:999px; padding:4px 10px; font-family:Arial, Helvetica, sans-serif; font-size:11px; line-height:14px; font-weight:700; letter-spacing:0.06em; text-transform:uppercase; color:#067647;">
                                            @yield('category_label')
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @yield('content')
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td class="email-footer-cell" style="background-color:#f8fafb; padding:20px 28px; border-top:1px solid #e4e7ec; text-align:center; font-family:Arial, Helvetica, sans-serif; font-size:12px; line-height:18px; color:#667085;">
                            <p style="margin:0 0 6px;">
                                This is an automated system notification.<br>
                                Please do not reply to this email.
                            </p>
                            <p style="margin:0; color:#98a2b3;">
                                &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
