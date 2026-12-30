# Email Validation for Nextcloud

An app that checks email addresses with [email-validation.org](https://email-validation.org/) in four places of your Nextcloud:

- **Contacts:** review the address books you choose. Write a result to its contact, or set a bad address aside. Both can be
  undone.
- **Mail:** a button in the message window checks the recipients before you send.
- **CSV file:** upload a list of contacts, see the highest cost, then start.
- **Forms:** one email question of a form is checked after each response.

The app sends no email and stops no message. It is free (MIT). Checks are a paid service: each uses at most one credit of
your account, and you see the highest cost first.

## What you need

- Nextcloud 33, 34 or 35 on PHP 8.2 or later, and access to its files.
- An [API key](https://email-validation.org/app/api-keys/) with **Validate addresses**, **Bulk lists** and **Read balance and
  usage**, and a daily credit cap.

## Install

The folder must be named `email_validation_org`. In the folder where your Nextcloud keeps added apps, usually `custom_apps`:

```bash
git clone --depth 1 --branch 1.0.1 https://github.com/email-validation-dev/email-validation-nextcloud.git email_validation_org
rm -rf email_validation_org/.git
```

Then, as an administrator, open **Apps**, find **Email Validation** and press **Enable**. The key, the region and who may use
the app are under **Administration settings**, **Email Validation**.

Every step, the costs and how to take it out again: https://email-validation.org/docs/guides/nextcloud/

## Good to know

- **Sent to us:** the email address from a contact, a message or a form. A CSV file goes as a whole.
- **Kept in your Nextcloud:** answers under a keyed hash, never the address. The API key is stored encrypted.
- **Tested** in Nextcloud 35.0.4 on PHP 8.4 with SQLite, against a stand-in for our API. Not yet tried on Nextcloud 33 or 34, or with
  MySQL or PostgreSQL: try it on a copy first.

Questions: support@email-validation.org
