<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Mudet - Registration Notification</title>
</head>
<body style="margin: 0; padding: 0; box-sizing: border-box; font-family: Montserrat, Arial, sans-serif;">
    <div style="margin: auto;width: 120px;">
      <img src="https://Mudet.com/assets/logopg-BXqGEkBn.png" alt="" style="width: 100%;">
    </div>
  <header style="background-color: #1F3E17;">
    <div style="margin: auto; color: white;text-align: center;padding: 20px 0px 20px 0px;">
      <h1>Welcome to Mudet</h1>
    </div>
  </header>

  <main style="margin: 0 100px;">
    <div style="width: 400px;margin: auto">
        <img src="https://resources.mudet.com/images/Hello-bro%201.png" alt="" style="width: 100%;">
    </div>

    <p><b>Dear {{$user->first_name . ' ' . $user->last_name}},</b></p>
    <p>Congratulations and welcome to Mudet ! 🎉 <br> We’re excited to have you join our growing family of health-conscious and financially empowered individuals. Your registration has been successfully confirmed, and you are now officially part of Africa’s most trusted health and wealth creation platform.Here’s what happens next:</p>

    <p class="text-gray-700 mb-1 sm:mb-2 font-semibold">LOGIN DETAILS:</p>
        <div class="text-gray-700 mb-4 sm:mb-6 space-y-1">
            <p><b>Username:</b> {{$user->username}}</p>
            <p><b>Password:</b>{{ $plainPassword }}</p>
                <p><b>Pin:</b> 1234</p>
    </div>

    <p>Need help or have questions?</p>
    <p>Our team is always ready to assist:</p>
    <p>info@mudet.com</p><br>

    <p>Warm regards,</p>
    <p>The Mudet Team</p>
  </main>

  <footer style="background-color: #1F3E17; margin-top: 50px;">
    <p style="text-align: center; color: #fbfcfb;padding: 30px 0px 30px 0px;">...Transforming lives through health and prosperity</p>
  </footer>
</body>
</html>
