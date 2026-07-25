You are a senior software architect and senior Laravel developer.

I want to build a modern web-based management panel specifically for Android devices running Termux.

The goal is to make an old Android phone behave like a lightweight Linux server with an intuitive GUI.

This is NOT intended to replace CasaOS, Coolify, Portainer, or Cockpit.

Instead, it should be optimized specifically for Termux.

==================================
PROJECT NAME
==================================

PocketOps

==================================
TECH STACK
==================================

Backend
- Laravel 12
- PHP 8.4+
- SQLite
- Laravel Sanctum
- Laravel Scheduler
- Laravel Queue

Frontend
- Livewire 3
- Bootstrap 5
- Alpine.js

Environment
- Termux
- Android
- No Docker
- No systemd
- SSH access available

==================================
GOALS
==================================

Create a beautiful dashboard for managing a Termux server.

The dashboard should feel similar to Coolify or CasaOS while being lightweight.

Everything should execute Termux/Linux commands underneath.

==================================
FEATURES
==================================

Dashboard

Display

- CPU Usage
- RAM Usage
- Storage Usage
- Battery %
- Battery Charging Status
- Temperature
- Uptime
- Network IP
- WiFi SSID
- Public IP
- Current User

Services

Detect

- SSH
- PHP
- Node
- Python
- Git
- PM2
- OpenClaw

Show

Running
Stopped
Unknown

Buttons

Start
Stop
Restart

==================================
TERMINAL
==================================

Browser terminal

Execute shell commands

Show output

Command history

Favorite commands

==================================
FILE MANAGER
==================================

Browse directories

Upload

Download

Delete

Rename

Move

Edit files

Syntax highlighting

==================================
GIT
==================================

Repository list

Clone repository

Git Pull

Git Push

Git Status

Branches

Commit history

Current branch

==================================
PROJECTS
==================================

Each project has

Name

Directory

Repository URL

Runtime

PHP

Node

Python

Custom

Commands

Start

Stop

Restart

Logs

Environment variables

==================================
LOG VIEWER
==================================

Real-time logs

Search logs

Download logs

Auto-refresh

==================================
PHP
==================================

Start PHP development server

Stop server

Restart

Select port

==================================
NODE
==================================

Start Node application

Restart

PM2 integration

==================================
PYTHON
==================================

Run Python application

Restart

==================================
OPENCLAW
==================================

Start

Stop

Restart

Health status

Configured AI Provider

API Keys stored securely

==================================
API KEYS
==================================

Encrypted storage

OpenAI

Claude

Gemini

OpenRouter

Groq

DeepSeek

==================================
SYSTEM
==================================

Disk usage

Memory

Running processes

Installed packages

Termux package manager integration

Package updates

==================================
SETTINGS
==================================

Theme

Dark Mode

Auto Refresh

SSH Information

Termux Information

==================================
SECURITY
==================================

Login page

Laravel Sanctum

CSRF

Rate limiting

Password hashing

Activity logs

==================================
UI
==================================

Modern

Responsive

Clean

Dark mode first

Inspired by

Coolify

CasaOS

Portainer

Not copied

Only inspired

==================================
ARCHITECTURE
==================================

Follow SOLID principles.

Use Repository Pattern where appropriate.

Use Service classes for all shell command execution.

Never execute shell commands directly from controllers.

Create a CommandRunner service responsible for safely executing whitelisted shell commands.

Implement proper validation and sanitization.

==================================
DELIVERABLE
==================================

Generate a complete technical specification including:

Project architecture

Folder structure

Database schema

Laravel models

Services

Livewire components

Routes

Controllers

Security architecture

Future roadmap

Development phases

After the specification, begin implementing the project one phase at a time.