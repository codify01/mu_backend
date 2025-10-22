<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Password Reset - mudet</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#1F3E17] font-sans">

  <!-- Header -->
<header class="bg-[#F7F4EF] py-4 border-b-4 border-[#1F3E17]">
    <div class="w-28 mx-auto">
      <img src="https://mudet.com/assets/logopg-BXqGEkBn.png" alt="mudet Logo" class="w-full">
    </div>
  </header>

  <!-- Main Content -->
<div class="mt-12">
    <main class="max-w-[95%] sm:max-w-[80%] md:max-w-[50%] mx-auto bg-white shadow-lg p-4 sm:p-8 rounded-2xl border-t-8 border-green-800">
        <h2 class="text-xl sm:text-2xl md:text-3xl font-bold text-center text-[#1F3E17] mb-4 sm:mb-6">
            Reset Your mudet Account Password
        </h2>

        <p class="text-gray-700 mb-2 sm:mb-4"><span class="font-bold">Hi {{$first_name}},</span></p>
        <p class="text-gray-700 mb-2 sm:mb-4">We received a request to reset your password.</p>

        <div class="my-4 sm:my-6 text-left">
            <a href="{{$resetUrl}}"
                class="inline-block w-full sm:w-auto px-4 sm:px-6 py-3 bg-[#1F3E17] text-white font-semibold rounded-lg shadow hover:bg-[#C1A060] transition text-center">
                Click here to reset your password
            </a>
        </div>

        <p class="text-gray-700 mb-2 sm:mb-4">Reset link expires in <span class="font-semibold">30 minutes</span>.</p>
        <p class="text-gray-700 mb-2 sm:mb-4">
            If you didn’t request a password reset, please ignore this message or contact support.
        </p>
        <p class="text-gray-700 mb-2 sm:mb-4">Never share this link with anyone.</p>
    </main>
</div>

<footer class="bg-[#F7F4EF] mt-12 py-4 text-center text-gray-700 text-sm fixed bottom-0 w-full">
    &copy; mudet <script>document.write(new Date().getFullYear())</script>. All rights reserved.
</footer>

</body>
</html>
