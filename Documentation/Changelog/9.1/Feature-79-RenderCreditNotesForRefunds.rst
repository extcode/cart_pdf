.. include:: ../../Includes.rst.txt

==============================================
Feature: #79 - Render credit notes for refunds
==============================================

See `Issue #79 <https://github.com/extcode/cart_pdf/issues/79>`__

Description
===========

cart 12.9 generates credit notes for refunds. A refund is passed as subject
of the document in the ``\Extcode\Cart\Event\Document\GenerateDocumentEvent``.

cart_pdf renders the credit note with the new templates in
:file:`Resources/Private/Templates/CreditNotePdf/` and the configuration
``plugin.tx_cartpdf.creditNotePdf``, provided by the site set
``extcode/cart-pdf-credit-note-pdf`` or the static TypoScript
"Shopping Cart - Cart Pdf - Credit Note PDF". The table shows the lines of
the refund instead of the products of the order, the summary shows the net
amount, the taxes per tax class and the gross amount of the refund. The
credit note shows its number and date and references the invoice of the
order.

The templates get the refund as ``{documentSubject}`` and the tax classes of
the order by uid as ``{taxClasses}``. A row of the table is rendered with
:file:`Order/Line.html` and the variable ``{line}``, the rows up to the
subtotal and the amount brought forward are passed as ``{lines}``.

The file is stored in the folder ``tx_cart/credit_note_pdf`` of the storage
1 and attached to the refund, not to the order item. The folder has to be
created like the folders of the other documents.

Documents with a subject are rendered with
``\Extcode\CartPdf\Service\DocumentSubjectRenderServiceInterface`` and written
with ``\Extcode\CartPdf\Service\DocumentSubjectFileWriterServiceInterface``.
The existing interfaces are unchanged and still used for documents without a
subject.

Impact
======

cart_pdf requires cart 12.9 or newer. Include the new site set or static
TypoScript to generate credit notes.

.. index:: TypoScript, Frontend, Backend
