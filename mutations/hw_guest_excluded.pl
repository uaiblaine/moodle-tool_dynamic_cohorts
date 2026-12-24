# HW: rules match the guest account.
s{ AND u\.id \<\> \:\{\$guestparam\}\)}{ AND u.id <> -:\{\$guestparam\})}s;
