### Expired sessions are deleted by the scheduler

Laravel deleted expired session files during about 1 in 50 web requests. With about 118,000 session files in
production, that scan took over 2 seconds. The session lottery is now off, and `session:prune-expired` runs hourly.
How long a session lasts has not changed. The scheduler must be running, or session files will build up.
