# Task 2: Design

## Architecture
```
Phone (Vue PWA) --HTTPS--> Laravel API --> MySQL
Kiosk (QR screen) ------->      |
                                +--> Queue --> Telegram (message + PDF)
```

## Check flow
```
Scan QR + GPS
 -> QR valid? -> assigned branch? -> accuracy OK? -> inside radius?   (else reject + log)
 -> open record?  yes: CHECK-OUT   no: CHECK-IN
 -> Telegram alert
 -> after check-out: nobody still open at branch? -> PDF report
```

## Tables
| Table | Columns |
|---|---|
| users | + is_admin |
| branches | name, latitude, longitude, radius_m, telegram_chat_id, qr_secret, kiosk_key |
| branch_user | branch_id, user_id |
| attendances | user_id, branch_id, work_date, check_in_at, check_out_at, coordinates |
| attendance_logs | user_id, branch_id, result, reason, distance_m |
| branch_reports | branch_id, work_date, sent_at |

## API
| Method | Path | Auth |
|---|---|---|
| POST | /api/login | none |
| POST | /api/logout | token |
| GET | /api/me | token |
| POST | /api/attendance/scan | token |
| GET | /api/kiosk/{branch}/qr | X-Kiosk-Key |
| POST/PUT | /api/admin/branches | admin |
| POST | /api/admin/users | admin |
| PUT | /api/admin/attendances/{id} | admin |
