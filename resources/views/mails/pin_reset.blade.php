<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>mudet</title>
</head>

<body style="margin:0;padding:0;box-sizing:border-box;">
    <header style="background-color:#1f3e17;">
        <div class="logo" style="margin:auto; width:120px;">
            <img src="../../images/image.png" alt="" style="width:100%;">
        </div>
    </header>

    <main style="margin:0 100px;">
        <h2
            style="font-family:Roboto,Helvetica,sans-serif;font-size:34px;font-weight:700;text-align:center;margin-top:20px;color:#1f3e17;">
            Reset Your mudet Account pin
        </h2>

        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;"><b>Hi {{ $first_name }},</b></p>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">We received a request to reset your pin.</p>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">
            <a href="{{ $resetUrl }}" style="display: inline-block; padding: 12px 20px; background-color: #1f3e17; color: #ffffff; text-decoration: none; border-radius: 5px;">
                Click here to reset your pin
            </a>
        </p>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">Reset link expires in 30min</p>
        <br>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">If you didn’t request a pin reset, please ignore this message or contact support.</p>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">Never share this link with anyone.</p>
        <br>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">Need help? <span
                style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">info@mudet.com</span></p>
        <br>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">Warm regards,</p>
        <p style="font-family:Montserrat,Arial,sans-serif;line-height:32.4px;">The mudet Team</p>
    </main>

    <footer style="background-color: #1f3e17; padding: 5px 100px; margin-top: 50px; color: #fbfcfb;">
        <p style="text-align: center;">&copy; mudet
            <script>
                let date = new Date();
                document.write(date.getFullYear());
            </script>. All rights reserved.
        </p>
    </footer>
</body>

</html>
