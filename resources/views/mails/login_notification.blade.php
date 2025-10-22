<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>mudet - Login Notification</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#1F3E17] font-sans">

  <header class="bg-[#F7F4EF] border-b-4 border-[#1F3E17] py-4">
    <div class="w-28 mx-auto">
      <img src="https://mudet.com/assets/logopg-BXqGEkBn.png" alt="mudet Logo" class="w-full">
    </div>
  </header>

<div class="mt-12">
    <main class="max-w-[95%] sm:max-w-[80%] md:max-w-[50%] mx-auto bg-white shadow-lg p-4 sm:p-8 rounded-2xl border-t-8 border-green-800">
        <h2 class="text-xl sm:text-2xl md:text-3xl font-bold text-center text-[#1F3E17] mb-4 sm:mb-6">
            New Login Detected on Your mudet Account
        </h2>

        <p class="text-gray-700 mb-2 sm:mb-4"><span class="font-bold">Hi {{$user->first_name}},</span></p>
        <p class="text-gray-700 mb-2 sm:mb-4">We noticed a new login to your mudet account.</p>

        <p class="text-gray-700 mb-1 sm:mb-2 font-semibold">DETAILS:</p>
        <div class="text-gray-700 mb-4 sm:mb-6 space-y-1">
            <p><b>Device/Browser:</b> {{$browser}}</p>
            <p><b>Location:</b> {{$location}}</p>
            <p><b>Time:</b> {{$time}}</p>
        </div>

        <p class="text-gray-700 mb-2 sm:mb-4">
            If this was you, no further action is needed.<br>
            If this wasn’t you, please secure your account immediately by resetting your password or contacting us.
        </p>
        <p class="text-gray-700 mb-2 sm:mb-4">Your security is important to us.</p>


        <p class="text-gray-700 mb-2">Need help?</p>
        <p class="text-green-800 mb-4 sm:mb-6">info@mudet.com</p>

        <p class="text-gray-700 mb-1">Warm regards,</p>
        <p class="text-gray-700 font-semibold">The mudet Team</p>

    </main>
</div>

  <footer class="bg-[#F7F4EF] mt-12 py-4 text-center text-gray-700 text-sm fixed bottom-0 w-full">
    &copy; mudet <script>document.write(new Date().getFullYear())</script>. All rights reserved.
  </footer>

</body>
</html>
