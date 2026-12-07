# Al Monal requested changes

## Rider App

- **Online payment proof** — Add a **Take Photo** option next to the existing attachment option. Open the device camera directly and attach the captured photo as payment proof.
- **Paid / Clear status** — Refresh the payment status when the admin marks an order as Paid / Clear. Show the updated status in the rider’s order list, order details, and history.
- **Rider history** — Keep each rider’s completed and cancelled orders in their history, along with the recorded payment status and any cancellation reason.
- **Cancellation** — Require the rider to select a reason from the list below before cancelling an order.
- **Duty time** — Update the rider’s duty start time when they go on duty and record when they go off duty. Display the current duty status and timestamp in the rider app.

## Admin Panel

- **Paid orders** — Show the latest payment status when the rider records an online payment. Paid / Clear orders should appear in the Orders list, the Paid online filter, and the order details, with the payment proof visible when attached.
- **Rider history** — Keep completed and cancelled orders accessible in the assigned rider’s history, including their payment status and any cancellation reason.
- **Rider assignment by city** — Only allow assignment to riders approved for the order’s destination city. Filter the rider dropdown by destination city and enforce the same rule on the server when assigning or reassigning an order. If a rider is ineligible, reject the assignment and show a clear error.
- **Searchable destination city** — Add search to the **Destination city** dropdown on the order creation form so admins can type a city name and select a matching result.
- **Cancellation** — Require the admin to select a reason from the list below before cancelling an order. Show the saved reason in the order details.
- **Seven-day order status breakdown** — Show **Cancelled** first in the dashboard’s order status breakdown for the last seven days.
- **Duty time** — Show each rider’s updated duty status and timestamps in the admin rider views.

## Cancellation reasons

Use the same options in the Rider App and Admin Panel.

1. Customer changed their mind
2. Customer did not place the order
3. Customer does not have the money
4. Customer wants to visit the shop
5. Customer changed the location
6. Customer already purchased the item
