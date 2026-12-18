.. include:: ../../Includes.rst.txt

==================================
Feature: #84 - Configuration check
==================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

cart_pdf checks the configuration of the documents of all sites, e.g. whether
the fonts are available, the files and stylesheets exist, the storage
folders exist and the documents can not be downloaded from outside. The result
is shown in the status report of the module :guilabel:`System > Reports`, if
``typo3/cms-reports`` is installed, and by the command
``vendor/bin/typo3 cart_pdf:check``, see :ref:`configuration-check`.

.. index:: Backend, CLI
