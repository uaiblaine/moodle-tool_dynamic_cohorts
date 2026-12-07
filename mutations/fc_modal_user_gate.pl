# FC: The condition modal is built for a condition the category manager may not use.
s{if \(\$scope !== null && !\$condition->scoped_user_may_use\(\)\) \{}{if (false) \{}s;
