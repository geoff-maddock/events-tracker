### A new password signs out other devices
- When an account's password changes, by the emailed link, by an admin or through the API, every other
  browser signed in to it is signed out on its next page, and is told why on the sign in page. The
  account's API tokens stop working too.
- Whoever changes their own password stays signed in where they did it, with "remember me" kept. A
  token used to change its own account's password keeps working.
- Nobody is signed out by the deploy itself.
