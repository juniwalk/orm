ORM
====

[![GitHub Release](https://img.shields.io/github/release/juniwalk/orm.svg?style=flat-square)](https://github.com/juniwalk/orm/releases)
[![Total Donwloads](https://img.shields.io/packagist/dt/juniwalk/orm.svg?style=flat-square)](https://packagist.org/packages/juniwalk/orm)
[![License](https://img.shields.io/packagist/l/juniwalk/orm.svg?style=flat-square)](https://mit-license.org)

Nice to have tools for doctrine/orm in nette framework.

### PostgreSQL advisory locks

Inside an active Doctrine transaction, call `$tableManager->createAdvisoryLock($key)`
or `$tableManager->createAdvisoryLock($key1, $key2)`. The method returns immediately
with `true` if the lock was acquired, or `false` if it is held by another
transaction. The lock is released when the transaction ends. A single key is a
64-bit integer; each of two keys must fit in a signed 32-bit integer. PostgreSQL
uses separate lock namespaces for the one-key and two-key forms.
Calling the method on another database platform or without an active
transaction throws `LogicException`.

Pass `blocking: true` to wait for the lock instead, for example
`$tableManager->createAdvisoryLock($key1, $key2, blocking: true)`. In blocking
mode, the method returns `true` after acquiring the lock; database errors
and timeouts still propagate.
