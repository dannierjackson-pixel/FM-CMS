' Family Market CMS - Client Ad Server
' Runs the ad server cron job without a visible console window.
' Developer Dannie R Jackson Copyright 2026
' All Rights Reserved.
Set shell = CreateObject("WScript.Shell")
shell.Run """C:\xampp\php\php.exe"" ""C:\xampp\htdocs\FM-CMS\ad-system\cron.php""", 0, True
