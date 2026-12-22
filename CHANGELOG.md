# Changelog

All notable changes to the OwnPass server are listed here, following
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## Unreleased

## 0.1.2 - 2026-12-22

- The command line client (`cli`) can log in.
- `/v1/server` reports the configured `TOMBSTONE_RETENTION_DAYS`.

## 0.1.0

- A complete rewrite of the server: zero-knowledge vault, sharing, device approval by mail, two-step verification
  and recovery keys.
- SQLite, PostgreSQL and MySQL are supported, chosen with `DATABASE_URL`.
- Published as the image `ghcr.io/ownpass/api-server`.
