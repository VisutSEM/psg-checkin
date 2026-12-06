# Task 1: Requirements

## Roles
- **Staff:** log in, scan branch QR, check in / out.
- **Admin:** manage branches and staff, correct records.
- **Kiosk:** screen at each branch showing a rotating QR.

## Functional
1. Check in / out only inside an assigned branch (QR + GPS radius).
2. Check out at the same branch as check-in.
3. One check-in and one check-out per work day.
4. Telegram message for every check-in / out.
5. When everyone who checked in at a branch has checked out, send a PDF report to that branch's Telegram group.
6. At 23:55, send the report anyway if someone forgot to check out.

## Non-functional
- HTTPS, Android Chrome and iOS Safari.
- Server time (Asia/Bangkok) only.

## Known limits
- GPS can be faked; a browser cannot reliably detect it.
- If someone arrives after a report was sent, an updated report is sent later.

## Done when
- [ ] Rules above confirmed with the business owner.
