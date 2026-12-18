.. include:: ../../Includes.rst.txt

==================================
Feature: #84 - Configuration check
==================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

Two commands check the documents of all sites, see
:ref:`configuration-check`:

*  ``vendor/bin/typo3 cart_pdf:check`` checks the configuration: whether the
   fonts are available, the files and stylesheets exist and the storage
   folders exist. It writes and requests nothing, e.g. to stop a deployment
   before a new release goes live.
*  ``vendor/bin/typo3 cart_pdf:check-access`` checks with a probe file whether
   the documents can be downloaded from outside, see
   :ref:`protect-the-documents`.

Both fail with an error. With ``typo3/cms-reports`` installed, the status
report of the module :guilabel:`System > Reports` shows both checks.

.. index:: Backend, CLI
