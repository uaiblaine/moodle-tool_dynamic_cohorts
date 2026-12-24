# HL: a user the conditions join twice is read twice.
s{\$matching \= \'SELECT DISTINCT u\.id}{\$matching = 'SELECT u.id}s;
