### Sign in or sign up with an emailed code (#2581)
- **No password, no link to click.** At `/login/code` a visitor enters their email address, gets a
  6-digit code, and types it on the same page. They are signed in there, in the browser they
  started in, with their address verified. An address without an account gets one. The sign in page
  offers it as "Email me a code instead", and the sign up page offers it first.
- **Follow and "I'm going" carry through.** A guest who clicked one is back on that page with it
  done as soon as the code is right.
- **New accounts** are called "Member 48213" until their owner picks a name, which a notice links
  to. The profile's address follows that first name. A password can be set from the profile menu.
- **Limits.** A code lasts 10 minutes, works once, only in the browser that asked for it, and stops
  after 5 wrong tries. An address gets at most 5 codes an hour and 10 a day, an IP 20 an hour
  (`signup.codes`). Codes are stored as keyed hashes in `login_codes`.
- **Spam and ban checks.** The form has the sign-up page's captcha, honeypot and disposable address
  check; new accounts get the same risk score, so a risky one waits for approval. A suspended or
  banned account isn't signed in.
- An account that signed up with a password but never verified is verified by a code, and that
  password stops working, since whoever chose it never showed the address was theirs. An address
  that an account was changed to and hasn't confirmed can't be used to get into that account.
- Needs `php artisan migrate`.
