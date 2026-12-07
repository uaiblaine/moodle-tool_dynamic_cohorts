# FE: Only username, idnumber and email follow the identity rule (the earlier list).
s{public const IDENTITY_FIELDS = \[[^\]]*\];}{public const IDENTITY_FIELDS = ['username', 'idnumber', 'email'];}s;
