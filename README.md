# MageOS AI Catalog Data Generation

[![Latest Stable Version](https://poser.pugx.org/mage-os/module-catalog-data-ai/v/stable)](https://packagist.org/packages/mage-os/module-catalog-data-ai)
[![License](https://poser.pugx.org/mage-os/module-catalog-data-ai/license)](https://packagist.org/packages/mage-os/module-catalog-data-ai)
[![Total Downloads](https://poser.pugx.org/mage-os/module-catalog-data-ai/downloads)](https://packagist.org/packages/mage-os/module-catalog-data-ai)

Automatically generate compelling product descriptions, meta titles, keywords, and SEO content using OpenAI's powerful language models. This Magento 2 extension seamlessly integrates AI content generation into your product workflow, improving SEO performance and customer experience while saving time on content creation.

## 🚀 Features

### **Automatic Content Generation**
- **Product Descriptions**: Generate both short and detailed product descriptions
- **SEO Meta Data**: Auto-create meta titles, descriptions, and keywords
- **Smart Prompts**: Customizable prompts with product variable substitution
- **Bulk Processing**: Mass enrich existing products with AI-generated content

### **Flexible Processing Options**
- **Real-time Generation**: Generate content immediately when products are saved
- **Asynchronous Processing**: Queue-based background processing for better performance
- **Safe Mode**: Only fill empty fields, preserving existing content
- **Override Mode**: Replace all content with fresh AI-generated versions

### **Advanced Configuration**
- **OpenAI Model Selection**: Support for all OpenAI chat completion models (GPT-3.5, GPT-4, GPT-4o, etc.)
- **Customizable Prompts**: Tailor generation prompts for each content type
- **Rate Limiting**: Built-in backoff mechanisms for API rate limits
- **Fine-tuning Controls**: Temperature, frequency penalty, and presence penalty settings

### **Review & Approval Workflow**
- **Enrichment Cache**: Hash-based lookup prevents duplicate API calls for identical inputs, saving cost and time
- **Admin Review Grid**: "AI Enrichment Review" page listing all generated content with filters, sorting, and mass actions
- **Approval Mode**: Optionally hold AI-generated content for admin review before it's written to products
- **Product Edit Indicators**: Inline status notes below enriched fields (Pending / Approved / Modified / Denied) with "View details" links

### **Also**
- **Mass Actions**: Bulk enrich products from admin grid
- **Queue Management**: Scalable async processing with Magento's queue system
- **Error Handling**: Robust error handling with retry mechanisms
- **Multi-store Support**: Configure different settings per store scope

## 📋 Requirements

- **PHP**: 8.1 or higher
- **Magento**: 2.4.x (compatible with both Magento 2 and Mage-OS)
- **OpenAI Account**: Active OpenAI account with API access
- **Composer**: For installation

## 🔧 Installation

```bash
composer require mage-os/module-catalog-data-ai
php bin/magento setup:upgrade
```

### Moving to Services → AI Integration

Run `bin/magento setup:upgrade` to move saved settings from `catalog_ai/…` to
`ai_integration/catalog_ai/…`. Each default, website and store view keeps its own overrides. If both
paths have a saved value at the same scope, the new path wins. The migration leaves inherited values
inherited and preserves encrypted keys and saved prompt rows.

- Update paths in deployment scripts, environment variables and locked settings in `app/etc/env.php`
  or `app/etc/config.php`. The patch only moves database rows. For example, the model now lives at
  `ai_integration/catalog_ai/settings/openai_model`.
- Review restricted Admin roles under **System → Permissions → User Roles**. The **AI Integration
  Section** permission (`Magento_Backend::ai_integration`) grants access to all groups in this section,
  including any installed translation or shopping assistant settings. The old catalog permission does
  not grant access automatically.
- Deploy the updated Admin static assets and clear the Magento cache.

### Upgrading from 1.0

The package is now called `mage-os/module-catalog-data-ai` (it was `mageos/module-catalog-data-ai`):

```bash
composer remove mageos/module-catalog-data-ai --no-update
composer require mage-os/module-catalog-data-ai:^2.0
php bin/magento setup:upgrade
```

`setup:upgrade` carries the 1.0 settings over:

- Prompts you changed under **Product Fields Auto-Generation** move into the new **Attribute Prompts** table, and a
  prompt you emptied stays off. Attributes you left at their default get the 2.0 default prompts, which now also
  cover the meta title, meta keywords and meta description.
- The upgrade encrypts a 1.0 OpenAI API key stored in the database. For a key managed outside the
  database, update your deployment to use `ai_integration/catalog_ai/settings/openai_key`.

## ⚙️ Configuration

### 1. Basic Setup

Navigate to **Stores → Configuration → Services → AI Integration → AI Data Enrichment**.

#### Essential Settings
- **Enable Module**: Turn on/off the extension
- **OpenAI API Key**: Your OpenAI API key (required)
- **OpenAI Organization ID**: Your organization ID (optional)
- **OpenAI Project ID**: Your project ID (optional)
- **Processing Mode**: Choose between real-time or asynchronous processing

#### Model Configuration
- **OpenAI Model**: Select your preferred model (recommended: `gpt-4o`)
- **Max Tokens**: Maximum tokens per request (default: 1000)

### 2. Content Field Configuration

Under **Product Fields Auto-Generation**, configure any text-compatible product attribute for AI enrichment. The dynamic table lets admins add rows, pick a target attribute, and define its prompt. No code changes needed to enrich custom attributes.

If the table is inherited, clear the checkbox above it to enable editing at the current scope.
Choose an attribute, then use **Insert recommended prompt** to replace the text in that row.
Changing the attribute alone keeps your text. Edit the inserted prompt and click **Save Config**
when ready. Custom attributes get suggestions for either a single line or a longer text field.

**Attribute dropdown** is filtered to `text`, `textarea`, and `texteditor` frontend inputs.

**Default prompts** ship for these attributes. Remove a row to stop generating that attribute:

| Attribute | Default Prompt |
|-----------|----------------|
| `short_description` | "Write a short product description for {{name}} that highlights the main reason to buy it. Under 100 words. Plain prose, no headings or bullet lists." |
| `description` | "Write a detailed product description for {{name}}. Open with a one-sentence hook. Follow with 4-6 bullet points covering the key features and benefits. Close with a short paragraph on use cases. Under 1000 words." |
| `meta_title` | "Write an SEO meta title for the product {{name}}. Under 60 characters. Include the product name near the start. No quotes, no trailing punctuation." |
| `meta_keyword` | "Write 5 to 10 SEO keywords for the product {{name}}, derived from its name and short description: {{short_description}}. Return a single comma-separated list. Lowercase. No duplicates, no hashtags, no trailing punctuation." |
| `meta_description` | "Write an SEO meta description for the product {{name}} based on its short description: {{short_description}}. Between 140 and 160 characters. One sentence. Include a clear value proposition. No quotes." |

Add rows for any custom attribute to extend coverage.

The OpenAI client sends the fields that still need content in one structured request per product.
Each field keeps its own instructions. Place a source field above any prompts that reference it.
For example, the default metadata prompts can use the short description generated in the same response.

If the model rejects structured output, the module requests each field separately. A partial response
keeps valid values and retries only missing, blank or invalid fields. Rate limits and server errors
use the bounded retry described below.

### 3. Advanced Settings

Fine-tune AI behavior:
- **System Prompt**: Instructions for AI behavior (default: "Be a content generator, just reply with the content, skip all introductions.")
- **Temperature**: Creativity level (0.0-1.0)
- **Frequency Penalty**: Reduce repetitive content (-2.0 to 2.0)
- **Presence Penalty**: Encourage variety (-2.0 to 2.0)

**Product Context Max Value Length** limits each value in the product information sent alongside the
prompts. The default is 500 characters. Set it to 0 to disable truncation. This context includes
searchable or storefront-visible attributes, even when the prompt does not reference them. Option
attributes use their store labels. Explicit `{{attribute_code}}` placeholders still use raw product data.

### 4. Asynchronous Processing Setup

For better performance with high-volume stores:

1. Enable **"Asynchronous enrichment"** in configuration
2. Run the queue consumer: `bin/magento queue:consumers:start mageosEnrichProductProcessor`

### 5. Enrichment Cache & Approval Workflow

Under **Settings**, two options control the review workflow:

- **Enrichment Cache**: The module checks each field separately. Reuse requires matching product context, prompt, referenced fields, system prompt, attribute and store view. Each product has its own record in `mageos_catalogai_product_enrichment`. Approvals, edits and denials apply only to that product.
- **Approval Workflow**: Depends on the cache being enabled. Choose between `auto-approve` (apply immediately) and `require-approval` (hold generated values until an admin reviews them in **Catalog → AI Enrichment Review**).

In `require-approval` mode, new enrichments are recorded with `pending` status and are not written to products until an admin approves them from the review grid.

## 📖 Usage

### Automatic Generation (New Products)

Once configured, the extension automatically generates content for new products when saved, based on your settings:

- **Real-time Mode**: Content generated immediately during product save
- **Async Mode**: Content generated in background via queue system

### Mass Content Generation (Existing Products)

For existing products without AI-generated content:

1. Go to **Catalog → Products**
2. Select products to enrich
3. Choose from Actions dropdown:
   - **AI Enrich**: Replace all content (overwrites existing)
   - **AI Enrich (Safe)**: Only fill empty fields
   - **AI Extract Attributes**: Run matching extraction rules and hold the results for review. The existing `mageosEnrichProductProcessor` worker handles both operations.

### Product Conditions and Prompt Preview

Open **Catalog → AI Prompt Rules** or **Catalog → AI Extraction Rules** and expand **Product Conditions**.
Use **+** to add a category, an attribute or a group of conditions. Leave the section empty to match all
products in the selected store views. To make a product attribute available here, enable **Use for Promo
Rule Conditions** in its storefront properties.

In a prompt rule, enter a product SKU under **Preview for SKU** and click **Preview Prompt**. The preview
substitutes product data into the current template, including unsaved edits. It does not save the rule,
update the product or call the AI provider.

### Reviewing Generated Content

When the enrichment cache is enabled, go to **Catalog → AI Enrichment Review** to see every generation. The grid supports:

- Filtering by product SKU, attribute, status, timestamps
- Opening a record to see the full prompt, edit the applied value, add notes, and change status
- Mass-approve, mass-deny, and mass-delete actions

### Product Edit Status Indicators

On the product edit form, enriched attribute fields show an inline status note beneath them:

- **Pending review** (orange): AI-generated, awaiting approval
- **Approved** (green): AI-generated and applied
- **Modified** (blue): AI-generated value was manually edited after the fact
- **Denied** (gray): Rejected by an admin

Each note includes a **View details** link that opens the full enrichment record in a new tab.

## 🤖 Supported OpenAI Models

### Recommended Models

| Model | Best For | Speed | Cost | Quality |
|-------|----------|--------|------|---------|
| **gpt-4o** | Production use | Fast | Medium | Excellent |
| **gpt-4-turbo** | High-quality content | Medium | High | Excellent |
| **gpt-3.5-turbo** | Budget-conscious | Very Fast | Low | Good |

### Model Requirements
- Must support **Chat Completions API**
- Must support **developer** role messages
- Recommended: Models with function calling capability

## 🎯 Prompt Customization

Try [eight prompts with sample inputs and outputs](docs/prompt-examples.md) for product cards,
long descriptions, structured HTML, metadata and custom attributes.

### Using Product Variables

Prompts support dynamic variables from product data:

```
Write a description for {{name}} priced at {{price}}. Key features: {{short_description}}
```

### Available Variables

Use the exact attribute code without spaces inside `{{attribute_code}}`. The module inserts the
product's current raw value. A missing value becomes empty, and a dropdown may supply an option ID.
Text attributes work well for facts you want the model to quote.

- `{{name}}`: Product name
- `{{price}}`: Product price
- `{{sku}}`: Product SKU
- `{{short_description}}`: Existing short description
- `{{meta_keyword}}`: Existing keywords
- Custom attributes: any EAV attribute on the product

### Best Practices for Prompts

1. **Be Specific**: Include detailed instructions about tone, length, and format
2. **Use Context**: Reference product attributes to create relevant content
3. **Set Constraints**: Specify word/character limits
4. **Define Format**: Request bullet points, paragraphs, or specific structures

## 🔧 Troubleshooting

### Common Issues

**API Key Errors**
- Verify your OpenAI API key is correct and active
- Check your OpenAI account has sufficient credits
- Ensure API key has appropriate permissions

**Rate Limiting**
- Text generation and extraction retry a transient HTTP error once. A retry delay over two seconds returns the error immediately so the worker or product save does not stall.
- Consider using async processing for bulk operations
- Monitor your OpenAI usage dashboard

**Content Not Generating**
- Ensure the module is enabled in configuration
- Check that product fields are empty (in safe mode)
- Verify prompts are configured for the desired attributes

**Queue Processing Issues**
- Ensure queue consumers are running
- Check Magento cron is functioning
- Monitor queue status in admin panel

### Performance Optimization

1. **Use Async Processing** for bulk operations
2. **Optimize Prompts** or choose a faster model to reduce token usage
3. **Configure Rate Limits** appropriately
4. **Monitor API Costs** regularly

## 🤝 Contributing

We welcome contributions! Please:

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests if applicable
5. Submit a pull request

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## 🙏 Credits

- **Author**: Ryan Sun (ryansun81@gmail.com)
- **Website**: [Sunmerce](https://www.sunmerce.com/)
- **Repository**: [mage-os-lab/module-catalog-data-ai](https://github.com/mage-os-lab/module-catalog-data-ai)

## 🆘 Support

- **Issues**: [GitHub Issues](https://github.com/mage-os-lab/module-catalog-data-ai/issues)
- **Documentation**: This README and inline code comments
- **Community**: [Mage-OS Discord](http://chat.mage-os.org)
