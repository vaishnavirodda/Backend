PriceLens | Local Android demo

Windows 10/11 x64
1. Extract the whole ZIP to a writable folder. Keep the folders together.
2. Install PriceLens.apk on your Android phone (Android 7 or later). Accept
   installation from your file manager only if you trust this package.
3. Connect one phone with a USB data cable. Enable Developer options and USB
   debugging on the phone, unlock it and allow this trusted laptop.
4. Double-click "Start PriceLens.cmd". Keep the console open and wait for
   "USB connected". Open PriceLens. On a new laptop, register a new account.

On later runs just connect the phone and start the backend the same way.
No Android Studio, Gradle, JDK, Node, XAMPP or database import is needed.
The launcher uses a local port between 8000 and 8010 and forwards the phone's
localhost:8000 to it. The window also shows the web portal address.
Use Ctrl+C to stop. Disconnect USB and revoke USB debugging when finished.

Data
The portable backend creates data/pricelens.sqlite on first use. Each copy
has its own users and history. It does not connect to the original MySQL
database. Keep the data folder private. Back it up with the server stopped.
Share the original ZIP, never a used folder. Use demo credentials.
Internet is required for live retailer prices. Prices, stock and store
coverage vary. Scheduled checks require a connected phone and running server.

Troubleshooting
If Windows reports VCRUNTIME140 missing, install Microsoft's Visual C++
2015-2022 x64 redistributable. If the phone is absent, use a data cable,
check the phone's USB authorization prompt and install its manufacturer's
USB driver if necessary. Close competing ADB tools or other PriceLens servers.
If an older APK has a different signature, Android will reject the update.
Do not uninstall it unless you are prepared to lose local app data.

macOS / Linux
Install PHP 8.2+ with PDO SQLite, DOM, cURL, OpenSSL and mbstring, plus adb
on PATH. Run "sh start.sh" from the extracted folder. The included runtime
and tools folders are for Windows only. Other operating systems are untested.

This is a local sideload build signed with the development certificate.
Keep the server on loopback. Do not publish this demo backend to the Internet.
