# Al Monal change request implementation

The changes cover the Laravel admin and rider API and the Flutter rider app. They follow the meeting summary and the project manager's clarification on city priority.

| Requirement | Implementation |
| --- | --- |
| Rider service cities | **Admin → Riders → Create/Edit** includes a **Service Cities** section with multiple selections. The available-jobs API returns assigned-city orders first, followed by other available orders. Each group keeps nearest-first ordering where distance is available. Existing rules for accepting orders apply to both groups. Riders with no assigned cities receive the usual nearest-first list. |
| Required cancellation reason | The rider selects a reason supplied by Laravel. Notes are optional for predefined reasons and required for **Other**. The reason and notes appear in the existing admin order history. Older APKs can still submit their required free-text reason. |
| Online payment plus COD | The assigned rider records the cumulative amount paid online before collecting cash and can attach an image. Laravel calculates the cash remainder. Flutter, admin order detail, rider history, and cash settlement use that remainder. Recording the full amount online leaves zero COD. |
| Duplicate open orders | Admin order creation checks existing open orders for the same normalized name or phone. If there is a match, the admin is sent to that order with an explanation. Completed and cancelled orders stop blocking new orders. The database serializes creation checks so two simultaneous submissions cannot both pass. |
| Rider app load and refresh | The initial load and refresh fetch the three order lists in parallel, with one available-jobs request per refresh. Repeated refresh actions share the in-flight request. Fresh results replace cached results, duplicate order IDs are suppressed, and the Android cache preserves the server's list order. Order loading no longer waits for a GPS fix. |

## Local setup

Run `php artisan migrate` against the intended database before deploying the updated API and rider app. The migration adds the rider–city relationship and the order-creation lock, and allows cancellation entries in order status history.

- [Local admin](http://127.0.0.1:8000/login)
- [Local Flutter preview](http://127.0.0.1:8081)

## Verification

The migration ran on the local MariaDB database. Local admin and API checks covered saving two service cities, city priority and unique orders, duplicate blocking by name and phone, reopening after cancellation, required notes for **Other**, split payment, and payment slip upload and retrieval. In the settlement check, SAR 35.25 was recorded online against a SAR 100 order and admin settled the remaining SAR 64.75. The rebuilt Flutter preview signed in through Chrome and made one successful request for each of the three order lists.

The general Laravel suite ran 25 tests. Sixteen passed, and nine still fail around the existing dashboard and profile routes. The older item-quantity migration was made compatible with SQLite so the suite could reach those checks.

## Scope and follow-up

- The cancellation picker uses the five examples from the meeting summary. The client can confirm the wording during acceptance testing.
- The payment flow records amounts received through an existing payment channel. Payment processing and refunds are outside the scope.
- Admin can view the split and settle the rider's cash. Entry of the online portion is in the rider app.
- A replacement Android APK, physical-device timing measurements, and production deployment are outside this local implementation and verification.

## Job detail responsiveness

Opening job details now calculates straight-line distance locally instead of waiting for a road-routing service. The Maps action continues to open driving directions. Flutter read requests time out after eight seconds so a stalled connection produces a retry message.

## Rider app reliability pass

- The authentication gate owns navigation after sign-in and sign-out. GPS runs in the home screen without blocking entry.
- Available, active, and completed tabs render as their responses arrive. If a refresh fails, the last successful list remains visible with a retry control.
- Tapping a job shows its summary immediately. Returning from an unchanged order keeps the current lists. Returning after a change refreshes them.
- Flutter reuses its HTTP client, bounds requests and uploads, and prevents repeated taps from submitting the same acceptance twice.
- Android list caches are scoped to the rider and written in batches. Laravel calculates item totals in the list queries, avoiding an extra item query for each completed order.

## Split payment at order creation

Admin can now choose **COD**, **Slip / Online**, or **Split Payment** under **Orders → Create → Payment**. Split Payment takes the amount already paid by slip and shows the remaining COD as the form total changes. The attachment is optional. Laravel validates the amount against the saved order total and uses the existing rider collection and settlement flow.

## Assign a rider when creating an order

**Orders → Create → Destination → Assign Rider** lets admin assign the order while saving it. Riders who serve the selected destination city are listed first. An assigned order goes to that rider's **My Jobs**. Unassigned orders stay in **Available** for riders to accept.

### Rider assignment refresh

Rider home refreshes **Available** and **My Jobs** every 15 seconds while visible and when the app resumes. Selecting **My Jobs** also refreshes the feeds immediately. Requests share the existing in-flight refresh, and background assignment checks skip the completed-order feed.

### Cancelled orders in rider history

**Done** includes completed and cancelled jobs assigned to the signed-in rider. Cancelled rows show their reason. **My Jobs** remains the list of open assignments.

### Rider account visibility

The app header shows the signed-in rider's name and initials. Tapping the header opens a read-only profile with their account email, phone, current duty status, and available vehicle details.

### Rider workflow polish

My Jobs supports search by order number, customer, and address. Available jobs highlight the rider's service area. Job details bring pickup and drop-off directions together, guide unpaid jobs to payment, and confirm cash collection before submitting. The rider has separate **Collect COD**, **Slip / Online**, and **Split Payment** actions. Split Payment shows the live cash remainder and allows an optional slip attachment.

### Rider app design refresh

Available, My Jobs, and Done use a bottom navigation bar. The job lists show readable status and cash due at a glance. Riders can browse while offline and go online from the Available screen. Job details show the route and payment status, with a fixed action that opens the three payment choices for unpaid jobs. The sign-in screen uses a compact layout and supports autofill and keyboard submission.
