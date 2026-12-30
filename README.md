# DCU Client View

Lets approved TCP staff pick a member from the front end of decorativeconcreteu.com and use the site as that member, starting at `/my-account/`. No wp-admin needed.

## Install
Upload the zip under Plugins > Add New > Upload, then activate. Nobody has access until you turn it on for them, administrators included.

## Turn it on for a person
Users > edit the person > check **Client View**. The Users list shows who has it, and Bulk actions can change several people at once. Changes apply on the person's next click, even mid-visit.

## Settings
**Settings > Client View** has the protected staff groups (accounts that can't be opened) and the visit log.

## How it works
- The staff member stays signed in as themselves. The visit is stored on their own login session, and front-end requests from that session run as the member. No login is created for the member.
- Visits end on "Return to my account", sign out, 2 hours, loss of staff access, or when this plugin is turned off.
- wp-admin always runs as the real staff member.
- Staff, administrators and anyone who can edit the site can't be opened.
- During a visit, staff can do anything the member can do: orders, saved cards, subscriptions, agreements, lessons, profile. DCU records it as the member's action. The log under Settings > Client View shows which staff member did it, and orders get a note.
- The member's login email, password and application passwords can't be changed during a visit. That would let someone sign in outside Client View.
- The IBrain OS tile signs the browser in on ibrainos.com. Returning does not end that; sign out there too.

## Hooks
| Filter | Use |
| --- | --- |
| `dcu_cv_can_view_member` ($allowed, $staff_id, $member_id) | Limit a rep to assigned members |
| `dcu_cv_visit_seconds` ($seconds) | Change the time limit |
| `dcu_cv_is_staff` ($is_staff, $user_id) | Change which accounts count as staff and can't be opened |
