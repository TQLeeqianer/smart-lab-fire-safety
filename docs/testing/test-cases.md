# Smart Lab Test Cases

| ID | Scenario | Expected result |
| --- | --- | --- |
| TC-01 | Valid administrator login | Token and user role are returned. |
| TC-02 | Invalid login | API returns 401. |
| TC-03 | Duty personnel creates an asset | API returns 403. |
| TC-04 | Administrator creates, updates and deletes an asset | CRUD responses succeed and record changes persist. |
| TC-05 | Administrator updates a sensor threshold | Valid threshold persists; non-positive temperature is rejected. |
| TC-06 | Duty roster end time is before start time | API returns 422. |
| TC-07 | Device normal reading | Reading is stored without an alert. |
| TC-08 | Device high temperature, smoke or flame reading | Reading and alert are stored; notification log is created. |
| TC-09 | Duty personnel acknowledges an alert | Acknowledgement and remarks are stored; alert status becomes Acknowledged. |
| TC-10 | Telegram credentials absent | Notification log remains pending and no network delivery is attempted. |
| TC-11 | Android release configuration | The release manifest declares network access and uses the Smart Lab application label and package ID. |
| TC-12 | Debug APK package inspection | The generated APK reports package ID `com.smartlab.firesafety` and label `Smart Lab Fire Safety`. |
| TC-13 | Authenticated user updates profile | The current user can update their own full name and phone number only. |
| TC-14 | Alert from an API-only sensor node | Alert History displays the node code and location returned by the API without relying on mock data. |

Run backend verification with `php artisan test` and Flutter verification with `flutter analyze` plus `flutter test`.
