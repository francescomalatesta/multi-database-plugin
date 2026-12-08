# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.1.0] - 2026-12-08

### Added

- "Multi Database" server feature: manage databases and users on every MySQL, MariaDB or PostgreSQL engine of a server, including engines installed outside Vito, found over SSH
- Overview and Refresh actions that list the engines with their databases and users
- Create and delete databases (PostgreSQL deletion can terminate open connections), create users, link them with read, write or admin permission, unlink them, change their password and delete them
- The engine Vito manages from its Databases page is never touched, and the plugin never writes to Vito's database tables
- REST API under `/api/projects/{project}/servers/{server}/multi-database`, with Vito's API keys
- The same operations as tools of Vito's MCP server (`projects_servers_multi_database_*`), with descriptions and input schemas
