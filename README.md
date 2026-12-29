# DCU Client View

Lets approved TCP staff pick a member from the front end of decorativeconcreteu.com and see the site as that member, starting at `/my-account/`. No wp-admin needed.

## Install
Upload the zip under Plugins > Add New > Upload, then activate. No other setup is needed: administrators and the LearnDash "Sales Team" group get the **View as client** button.

## Allow or block one person
Users > edit the person > **Client View**: follow their role and group, Allowed, or Not allowed. The Users list shows who has it, and Bulk actions can change several people at once. This setting beats the staff groups and applies on the person's next click, even mid-visit.

## Settings
Change the staff groups, turn on 4Ls feedback, and read the visit log under **Settings > Client View**.

## How it works
- The staff member stays signed in as themselves. The visit is stored on their own login session, and front-end requests from that session run as the member. No login is created for the member.
- Visits end on "Return to my account", sign out, 2 hours, loss of staff access, or when this plugin is turned off.
- wp-admin always runs as the real staff member.
- Staff, administrators and anyone who can edit the site can't be opened.
- Visits are view only. Saves, carts, checkout, payment methods, agreements, lesson completion and one-click sign-in to other sites are refused and logged.

## Hooks
| Filter | Use |
| --- | --- |
| `dcu_cv_can_view_member` ($allowed, $staff_id, $member_id) | Limit a rep to assigned members |
| `dcu_cv_allowed_ajax_actions` ($actions) | Allow another admin-ajax action during a visit |
| `dcu_cv_visit_seconds` ($seconds) | Change the time limit |
| `dcu_cv_is_staff` ($is_staff, $user_id) | Change who counts as staff (staff get the picker and can't be opened) |
