# Spec Delta

## ADDED Requirements

### Requirement: Download traffic uses the configured egress proxy

The service SHALL route all yt-dlp network traffic — link probing, size
estimation and media transfer — through the deployment's egress proxy when one
is configured, and directly when none is configured.

#### Scenario: Link probing through the proxy

- **WHEN** a requester sends a link while the deployment has an egress proxy configured
- **THEN** the link probe is performed through that proxy

#### Scenario: Media transfer through the proxy

- **WHEN** a Download Task runs while the deployment has an egress proxy configured
- **THEN** the media transfer is performed through that proxy

#### Scenario: Deployment without a proxy

- **WHEN** the deployment has no egress proxy configured
- **THEN** yt-dlp runs with direct egress

#### Scenario: Proxy unreachable

- **WHEN** the egress proxy cannot be reached during a link probe
- **THEN** the requester gets the existing "could not read this link" reply
- **AND** no Download Task is created
