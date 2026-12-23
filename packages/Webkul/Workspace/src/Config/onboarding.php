<?php

return [
    'general-sales' => ['name' => 'General Sales', 'stages' => ['New prospect', 'Contacted', 'Discovery booked', 'Proposal sent', 'Negotiation'], 'won' => 'Customer', 'lost' => 'Lost / nurture'],
    'real-estate' => ['name' => 'Real Estate', 'stages' => ['New inquiry', 'Qualified buyer / seller', 'Consultation booked', 'Viewing / listing', 'Offer submitted', 'Under contract'], 'won' => 'Closed', 'lost' => 'Lost / nurture'],
    'wholesaling' => ['name' => 'Real Estate Wholesaling', 'stages' => ['New seller lead', 'Contacted', 'Appointment', 'Offer made', 'Under contract', 'Dispositions'], 'won' => 'Assigned / closed', 'lost' => 'Lost / nurture'],
    'mortgage' => ['name' => 'Mortgage', 'stages' => ['New inquiry', 'Pre-qualification', 'Application received', 'Documents collected', 'Underwriting', 'Clear to close'], 'won' => 'Funded', 'lost' => 'Withdrawn / declined'],
    'business-brokers' => ['name' => 'Business Brokers', 'stages' => ['New prospect', 'Qualified buyer / seller', 'NDA signed', 'Information shared', 'LOI received', 'Due diligence'], 'won' => 'Closed', 'lost' => 'Lost / nurture'],
    'equipment-finance' => ['name' => 'Equipment Finance', 'stages' => ['New inquiry', 'Application received', 'Documents collected', 'Credit review', 'Approved', 'Agreement sent'], 'won' => 'Funded', 'lost' => 'Declined / nurture'],
    'home-services' => ['name' => 'Home Services', 'stages' => ['New request', 'Contacted', 'Site visit booked', 'Estimate sent', 'Job scheduled'], 'won' => 'Job completed', 'lost' => 'Lost / nurture'],
    'insurance' => ['name' => 'Insurance', 'stages' => ['New inquiry', 'Needs assessed', 'Quote prepared', 'Quote sent', 'Application submitted'], 'won' => 'Policy bound', 'lost' => 'Lost / nurture'],
    'legal' => ['name' => 'Legal', 'stages' => ['New inquiry', 'Intake completed', 'Consultation booked', 'Conflict check', 'Engagement sent'], 'won' => 'Client retained', 'lost' => 'Declined / nurture'],
    'funeral-homes' => ['name' => 'Funeral Homes', 'stages' => ['New inquiry', 'Family contacted', 'Consultation booked', 'Arrangement proposed', 'Arrangements confirmed'], 'won' => 'Service completed', 'lost' => 'Closed / nurture'],
    'staffing' => ['name' => 'Staffing', 'stages' => ['New prospect', 'Discovery booked', 'Requirements received', 'Agreement sent', 'Search started'], 'won' => 'Placement made', 'lost' => 'Lost / nurture'],
    'other' => ['name' => 'Other / custom', 'stages' => ['New prospect', 'Contacted', 'Discovery booked', 'Proposal sent', 'Negotiation'], 'won' => 'Customer', 'lost' => 'Lost / nurture'],
];
