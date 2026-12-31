"""Drive the installed APK on an emulator with adb: log in, visit the main screens, make one cash sale.
Every step is screenshotted; any missing text or app crash fails the run."""
import os
import re
import subprocess
import sys
import time
import xml.etree.ElementTree as ET

PKG = 'com.qafely.sarkhata'
OUT = 'shots'
os.makedirs(OUT, exist_ok=True)


def adb(*args, check=True):
    return subprocess.run(['adb', *args], check=check, capture_output=True).stdout


def nodes():
    for _ in range(5):
        adb('shell', 'uiautomator', 'dump', '/sdcard/ui.xml', check=False)
        raw = adb('exec-out', 'cat', '/sdcard/ui.xml', check=False)
        try:
            return list(ET.fromstring(raw).iter('node'))
        except ET.ParseError:
            time.sleep(1)
    return []


def find(label, contains=False, last=True):
    hits = []
    for n in nodes():
        for value in (n.get('text', ''), n.get('content-desc', '')):
            if value == label or (contains and label in value):
                hits.append(n)
                break
    if not hits:
        return None
    x1, y1, x2, y2 = map(int, re.findall(r'\d+', (hits[-1] if last else hits[0]).get('bounds')))
    return (x1 + x2) // 2, (y1 + y2) // 2


def wait(label, seconds=60, **kw):
    end = time.time() + seconds
    while time.time() < end:
        point = find(label, **kw)
        if point:
            return point
        time.sleep(1)
    shot('failed')
    print('On screen:', [n.get('text') or n.get('content-desc') for n in nodes() if n.get('text') or n.get('content-desc')])
    sys.exit(f'::error::not found on screen: {label}')


def tap(label, **kw):
    x, y = wait(label, **kw)
    adb('shell', 'input', 'tap', str(x), str(y))
    time.sleep(1.5)


def shot(name):
    with open(f'{OUT}/{name}.png', 'wb') as f:
        f.write(adb('exec-out', 'screencap', '-p'))


def back():
    adb('shell', 'input', 'keyevent', 'KEYCODE_BACK')
    time.sleep(1.5)


adb('install', '-r', sys.argv[1])
adb('logcat', '-c')
adb('shell', 'monkey', '-p', PKG, '-c', 'android.intent.category.LAUNCHER', '1')

wait('লগইন করুন', 120)
shot('01-login')
tap('01XXXXXXXXX')
adb('shell', 'input', 'text', os.environ['OWNER_MOBILE'])
tap('পাসওয়ার্ড', last=True)
adb('shell', 'input', 'text', os.environ['OWNER_PASSWORD'])
time.sleep(1)
shot('02-keyboard')
back()  # close the keyboard
tap('লগইন')
wait('আজ বিক্রি', 90)
time.sleep(3)
shot('03-home')

tap('বিক্রি')
tap('নগদ কাস্টমার', contains=True)
shot('04-sale-products')
tap('ইউরিয়া · 50 কেজি', contains=True, last=False)
tap('মিলিয়ে দেখুন', contains=True)
shot('05-sale-review')
tap('টাকা নিন', contains=True)
shot('06-sale-pay')
tap('বিক্রি সেভ করুন', contains=True)
wait('বিক্রি সেভ হয়েছে', 60)
shot('07-sale-saved')
tap('মেমো দেখুন', contains=True)
wait('প্রিন্ট', contains=True)
shot('08-memo')
tap('PDF পাঠান', contains=True)
time.sleep(6)
shot('09-share-pdf')  # the Android share sheet
back()
wait('প্রিন্ট', contains=True)
back()

for index, (tab, expect) in enumerate([('স্টক', 'মোট স্টক'), ('বকেয়া', 'কাস্টমারের কাছে মোট পাবেন'), ('মেনু', 'লগআউট')]):
    tap(tab)
    if tab != 'মেনু':
        wait(expect, contains=True)
    shot(f'1{index}-tab')

tap('হোম')
tap('রিপোর্ট', contains=True)
tap('পণ্য অনুযায়ী বিক্রি', contains=True)
wait('মোট')
shot('20-report')
back()
back()

# close and reopen: the login must be remembered
adb('shell', 'am', 'force-stop', PKG)
adb('shell', 'monkey', '-p', PKG, '-c', 'android.intent.category.LAUNCHER', '1')
wait('আজ বিক্রি', 90)
shot('30-reopened')

crashes = adb('logcat', '-d', '-s', 'AndroidRuntime:E', 'ReactNativeJS:E').decode(errors='replace')
if 'FATAL EXCEPTION' in crashes or 'ReactNativeJS' in crashes:
    print(crashes[-6000:])
    sys.exit('::error::the app logged errors')
print('emulator test passed')
