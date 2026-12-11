import React from 'react';
import type { DriverActiveRide } from '../api/driver';
import { DriverOfferCard } from './DriverOfferCard';

/** Zelfde detailkaart als Aanvragen, met trip-acties (Navigeer / Rit starten). */
export function DriverTripCard({
  ride,
  variant,
  busy,
  highlighted,
  onHighlightEnd,
  expandOnce,
  onExpandedChange,
  onStart,
  onComplete,
  onCancel,
  onOpenMaps,
  onChat,
  chatAttention,
  onArchive,
  archived,
  onProposePickup,
  onRelease,
}: {
  ride: DriverActiveRide;
  variant: 'active' | 'scheduled' | 'overdue' | 'completed';
  busy?: boolean;
  highlighted?: boolean;
  onHighlightEnd?: () => void;
  expandOnce?: boolean;
  onExpandedChange?: (expanded: boolean) => void;
  onStart?: () => void;
  onComplete?: () => void;
  onCancel?: () => void;
  onOpenMaps?: () => void;
  onChat?: () => void;
  chatAttention?: boolean;
  onArchive?: () => void;
  archived?: boolean;
  onProposePickup?: () => void;
  onRelease?: () => void;
}) {
  return (
    <DriverOfferCard
      ride={ride}
      variant={variant}
      busy={busy}
      highlighted={highlighted}
      onHighlightEnd={onHighlightEnd}
      expandOnce={expandOnce}
      onExpandedChange={onExpandedChange}
      onStart={onStart}
      onComplete={onComplete}
      onCancel={onCancel}
      onOpenMaps={onOpenMaps}
      onChat={onChat}
      chatAttention={chatAttention}
      onArchive={onArchive}
      archived={archived}
      onProposePickup={onProposePickup}
      onRelease={onRelease}
    />
  );
}
