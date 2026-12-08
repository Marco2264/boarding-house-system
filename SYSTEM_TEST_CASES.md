# Boarding House Management System — acceptance test cases

Use a disposable XAMPP test database. Run each case from its stated starting condition. Reset the fixtures between cases so that a payment, booking, transfer, or lockout from one case cannot affect another. Use the application’s configured local date for D. Billing cycles span 30 days.

## Test data

| Fixture | Starting condition |
|---|---|
| Accounts | One active admin and one active staff user without user-management permissions. Use a separate browser session for each. |
| Room A | ₱2,000 per room, capacity 2. |
| Room B | ₱1,000 per person, capacity 2. |
| Room C | ₱1,500 per room, capacity 2. |
| Boarders | Ana and Ben have distinct IDs. Assign them only as specified in each case. |
| Current bill | Unless stated otherwise, use an open cycle starting on D with no receipts, advances, refunds, or older balances. For next-cycle checks use a dated test fixture or the billing integration script. |

## Access, settings, and logs

| ID | Starting condition and steps | Expected result |
|---|---|---|
| ACC-01 | Sign in as the active admin, open Rooms, sign out, then reload the protected Rooms URL. | Rooms loads while signed in. After sign-out, a fresh request requires authentication. |
| ACC-02 | Using an isolated test account and IP, submit one wrong password, then four more within 15 minutes. Try the correct password during the lock. | The first rejection uses generic credentials wording and shows 1/5. At the fifth failure a remaining lock time appears. The correct password does not bypass the lock. |
| ACC-03 | As restricted staff, open the administration URL for managing users. | Access is denied and no account changes occur. |
| ACC-04 | In Settings, change the admin’s display name, save, close, and reopen. | Save becomes available after editing. The saved name persists and the success feedback is visible. |
| ACC-05 | Create a uniquely named test room. As admin, find its creation in Activity Logs and open its details where available. | The entry identifies the action, actor, and time. The logs page offers no edit or delete action and has no IP address column. |

## Rooms, boarders, and public bookings

| ID | Starting condition and steps | Expected result |
|---|---|---|
| DIR-01 | Create Room B with its fixture price, capacity and billing type. Reopen Edit, change its description, and save. | The saved fields persist. After the success alert closes, the Rooms table and its action menus remain usable. |
| DIR-02 | Start with empty Room A. Use Add Boarder for Ana, then Ben. Try to add a third boarder. | The room progresses from 2/2 available to 1/2 available to Full. The third assignment is blocked. Both boarder IDs and names are visible. |
| DIR-03 | Create an unassigned boarder with a mobile number and classification. Search their unique name and open their profile. | One matching boarder appears. The ID, name, mobile number and classification match the saved profile. |
| DIR-04 | Give Ana a first move-in date 12 days before D and transfer her to another room today. Check the Boarders table and profile. | The displayed stay is 12 days and the original move-in date is retained across the transfer. |
| BKG-01 | Publish an available test room. As a guest, browse rooms, select it, fill in the required reservation fields, and submit once. | A confirmation shows a reference, applicant, room and pending status. The same reference appears in staff Bookings. |
| BKG-02 | Open a pending one-person reservation for an empty room. Click Accept, cancel the confirmation, then accept and confirm. | Cancel leaves it pending. Confirmation checks in the applicant once, creates one active assignment and consumes one space. |
| BKG-03 | Open another pending request. Click Reject, cancel, then reject and confirm. | Cancel leaves it pending. Confirmation records rejection and creates no active boarder assignment. |
| BKG-04 | With one space left and two pending one-person requests, use two admin sessions to confirm acceptance at nearly the same time. | Only one request consumes the space. The other receives a capacity or changed-state message. The room never exceeds capacity. |

## Rent, payments, and adjustments

| ID | Starting condition and steps | Expected result |
|---|---|---|
| PAY-01 | Assign Ana and Ben to Room A. Record ₱2,000 from Ana through room Manage Payment. Reopen from both boarders. | The shared bill is Paid for both boarders, the remaining balance is ₱0, and sales contain one ₱2,000 receipt. |
| PAY-02 | In Room B, record ₱1,000 from Ana with both boarders owing ₱1,000 each. | Ana’s balance is ₱0. Ben still owes ₱1,000. |
| PAY-03 | Ana alone owes ₱2,000 in A. Enter ₱700, review the confirmation, cancel, then complete the payment once. | Cancel creates no receipt. Confirmation creates one ₱700 receipt and leaves ₱1,300 due. Reopening shows the same balance. |
| PAY-04 | With the current Room A bill fully paid, select Pay in advance and pay the next bill. | The next billing period is shown before confirmation. The new receipt is an advance payment. The original bill remains paid. |
| PAY-05 | Ana and Ben are in B. Set Ben’s boarder rent to ₱700 with Include current bill unchecked. Generate the next cycle. | Existing ₱1,000 bills are unchanged. The next bills are ₱1,000 for Ana and ₱700 for Ben. Room B still lists ₱1,000. |
| PAY-06 | Ana is the only boarder in A and has paid ₱700 toward ₱2,000. Set boarder rent to ₱1,000 and check Include current bill. | The current charge is ₱1,000, the receipt remains ₱700, and ₱300 remains due. The next new bill is ₱1,000. Room A still lists ₱2,000 per room. |
| PAY-07 | Repeat PAY-06 with ₱1,200 already paid. Attempt to set current and future rent to ₱1,000. | The adjustment is rejected. The current charge, receipt, and future assignment rate retain their previous amounts. No automatic refund is recorded. |
| PAY-08 | With two active boarders in per-room Room A, open Manage Room for Ana. | The sole-tenant rent editor is unavailable. The shared bill remains a single room charge. |
| PAY-09 | Open the boarder profile and payment view several times during one billing cycle, then generate the next cycle twice. | Each applicable cycle has one invoice per boarder billing record. Repeated visits create no additional charges or receipts. |

## Transfers, maintenance, and departure

| ID | Starting condition and steps | Expected result |
|---|---|---|
| MOV-01 | With Ana alone in A, use Rooms → Transfer boarder. Choose B, review the billing warning, and cancel. | The destination picker opens directly. Cancel preserves the original assignment, bill and receipts. |
| MOV-02 | With Ana and Ben in A, use Transfer boarder, select Ben and confirm an eligible transfer to B. | A boarder chooser appears first. Only Ben moves. The old and new rooms’ occupancy and history reflect that transfer. |
| MNT-01 | With Ana and Ben in A, enable maintenance and cancel the transfer prompt. Reopen the room. | Maintenance stays off, both boarders stay in A, and no transfer history is added. |
| MNT-02 | Start with A’s shared bill paid. Enable maintenance, relocate Ana to B and Ben to C, then save. | A shows Under maintenance and both boarders with their destinations. Each destination shows its actual occupant and original room. Manage Payment identifies the billed and current rooms. Both boarders retain Paid on A’s bill. |
| MNT-03 | Two boarders need relocation but only one destination space remains. Attempt to enable maintenance. | The operation cannot complete. Both original assignments and room availability remain intact. |
| MNT-04 | After MNT-02, disable maintenance. Choose Return for Ana and Stay permanently for Ben. Apply and save. | A reopens. Ana returns to A; Ben stays in C. Both temporary badges clear. The paid cycle retains its original terms. Ben joins C’s billing on his next cycle. |
| MNT-05 | After MNT-02, open the maintenance completion picker, enter choices and cancel before saving. | A remains under maintenance. Neither boarder’s assignment or billing terms change. |
| OUT-01 | Use two boarders who contributed ₱300 and ₱1,700 to A’s current shared bill. Move the ₱300 payer out without refund and confirm. | The departure is recorded once. The ₱300 contribution remains and the other boarder’s shared bill stays Paid. |
| OUT-02 | Repeat OUT-01 from fresh data and confirm a refund for the ₱300 payer. | Only ₱300 is refunded. The other boarder’s ₱1,700 receipt is retained and ₱300 remains on the shared bill. |
| OUT-03 | Set a shared room to ₱1,000. After 29 unpaid days, move one of two boarders out with the admin override. Have the remaining boarder pay the full ₱1,000 for that period. Reopen the Boarders list and delete the former boarder. | Collect outstanding balance disappears for the former boarder. A stale collection request is rejected. Deletion succeeds and the room retains exactly one ₱1,000 receipt. |
| OUT-04 | Repeat OUT-03 with a separate ₱250 unpaid final bill from an earlier room. | The collection form shows only ₱250. Deletion remains blocked for ₱250, and the shared room retains exactly one ₱1,000 receipt. |

## Reports and interface

| ID | Starting condition and steps | Expected result |
|---|---|---|
| RPT-01 | In an otherwise empty test month, record ₱2,000 and ₱1,000 in valid receipts. Refund ₱300 against the latter. Open Sales Overview for the month. | Gross receipts total ₱3,000, refunds ₱300, and net sales and monthly revenue are ₱2,700. Unpaid room charges do not increase revenue. |
| RPT-02 | Filter Sales Overview by a unique boarder and date range. Apply, export CSV, and compare the rows to the table. | Payment IDs, boarder names, rooms, payment types, dates, amounts, refunds, and net sales match the filtered result. Other boarders are excluded. |
| UX-01 | At desktop width open the final room row’s actions near the bottom edge. At 390px width open the same room’s action sheet. | Actions are reachable at both widths. The mobile card preserves boarder IDs, names and relocation labels; selecting Transfer boarder starts the same flow. |
| UX-02 | In light and dark mode, navigate Settings by keyboard. Open and close it using Escape and the backdrop, then interact with the underlying page. | Text and focus indicators remain readable. Focus stays inside the open modal. Closing restores access to the page without a lingering overlay. |

## Recording results

Record each execution separately. Mark a case **Pass** only after observing every expected result. Use **Blocked** when its starting condition cannot be prepared.

| Case ID | Build / date | Browser or device | Actual result / evidence | Pass / Fail / Blocked | Issue |
|---|---|---|---|---|---|
| | | | | | |

Related automated checks are in the scripts directory. In particular, test_relocation_billing.php exercises shared paid status, partial individual payments, and the change of billing period after a permanent relocation. See TESTING.md for the existing integration test inventory.
