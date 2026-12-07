# FD: A category manager matches on the authentication method without viewalldetails for the site.
s{return has_capability\('moodle/user:viewalldetails', \$system\);}{return true;}s;
